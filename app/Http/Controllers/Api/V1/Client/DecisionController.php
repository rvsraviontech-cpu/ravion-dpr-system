<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ClientControl\ClientProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DecisionController extends Controller
{
    private function authorizeProject(Request $request, Project $project, ClientProjectAccess $access): int
    {
        $client = $request->user('client_mobile');
        abort_unless($client, 401);
        $access->assertAllowed($client, (int) $project->id);
        return (int) $client->getKey();
    }

    private function visible(int $projectId)
    {
        return DB::table('client_decisions')
            ->where('project_id', $projectId)
            ->whereNotNull('published_at')
            ->whereNull('withdrawn_at')
            ->whereIn('status', ['Published', 'Responded', 'Acknowledged', 'Closed']);
    }

    private function ok(string $message, array $data)
    {
        return response()->json(['success'=>true,'message'=>$message,'data'=>$data])
            ->header('Cache-Control','private, no-store');
    }

    private function item(object $d, int $clientId): array
    {
        $pending = DB::table('client_decision_clarifications')->where('decision_id',$d->id)->whereNull('replied_at')->exists();
        $final = DB::table('client_decision_responses')->where('decision_id',$d->id)->whereIn('response',['Approve','Reject']);
        $own = (clone $final)->where('client_user_id',$clientId)->orderByDesc('id')->first(['response','option_id','comments','responded_at','acknowledged_at']);
        $canRespond = $d->status === 'Published' && !$pending && !$final->exists();
        return ['id'=>(int)$d->id,'reference'=>$d->reference,'title'=>$d->title,'category'=>$d->category,
            'description'=>$d->description,'status'=>$d->status,'published_at'=>$d->published_at,
            'response_due_at'=>$d->response_due_at,'has_cost_impact'=>(bool)$d->has_cost_impact,
            'has_time_impact'=>(bool)$d->has_time_impact,'impact_details'=>$d->impact_details,
            'pending_clarification'=>$pending,'can_respond'=>$canRespond,
            'overdue'=>$canRespond && $d->response_due_at !== null && substr($d->response_due_at,0,10) < today()->toDateString(),
            'response'=>$own];
    }

    public function index(Request $request, Project $project, ClientProjectAccess $access)
    {
        $clientId=$this->authorizeProject($request,$project,$access);
        $rows=$this->visible((int)$project->id)->orderByRaw("CASE WHEN status = 'Published' THEN 0 ELSE 1 END")
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(15);
        return $this->ok('Published decisions retrieved.', ['project_id'=>(int)$project->id,
            'decisions'=>array_map(fn($d)=>$this->item($d,$clientId),$rows->items()),
            'pagination'=>['current_page'=>$rows->currentPage(),'last_page'=>$rows->lastPage(),'per_page'=>$rows->perPage(),'total'=>$rows->total()]]);
    }

    public function show(Request $request, Project $project, int $decision, ClientProjectAccess $access)
    {
        $clientId=$this->authorizeProject($request,$project,$access);
        $d=$this->visible((int)$project->id)->where('id',$decision)->first(); abort_unless($d,404);
        $item=$this->item($d,$clientId);
        $item['options']=DB::table('client_decision_options')->where('decision_id',$decision)->orderBy('sort_order')->orderBy('id')->get(['id','label','details']);
        $item['files']=DB::table('client_decision_files')->where('decision_id',$decision)->orderBy('id')->get(['id','original_name','mime_type','size_bytes']);
        $item['clarifications']=DB::table('client_decision_clarifications')->where('decision_id',$decision)->orderBy('id')->get(['id','question','requested_at','reply','replied_at']);
        return $this->ok('Published decision retrieved.',['project_id'=>(int)$project->id,'decision'=>$item]);
    }

    public function respond(Request $request, Project $project, int $decision, ClientProjectAccess $access)
    {
        $clientId = $this->authorizeProject($request, $project, $access);
        $validated = $request->validate([
            'response' => ['required', 'in:Approve,Reject,Request Clarification'],
            'option_id' => ['nullable', 'integer'],
            'comments' => ['nullable', 'string', 'max:5000'],
            'confirm_response' => ['accepted'],
        ]);
        if ($validated['response'] === 'Approve' && empty($validated['option_id'])) {
            throw ValidationException::withMessages(['option_id' => 'Select an option to approve.']);
        }
        if ($validated['response'] !== 'Approve' && blank($validated['comments'] ?? null)) {
            throw ValidationException::withMessages(['comments' => 'Please explain your rejection or clarification request.']);
        }
        DB::transaction(function () use ($project, $decision, $clientId, $validated, $request, $access) {
            // Lock decision to prevent two simultaneous responses and withdrawal races.
            $item = DB::table('client_decisions')->where('id', $decision)
                ->where('project_id', $project->id)->lockForUpdate()->first();
            abort_unless($item && $item->status === 'Published' && $item->published_at !== null
                && $item->withdrawn_at === null, 409, 'This decision is no longer accepting responses.');
            // Recheck grant at write time.
            $client = $request->user('client_mobile');
            abort_unless($access->grants($client,(int)$project->id)->orderBy('id')->lockForUpdate()->first(),403);
            $access->assertAllowed($client, (int) $project->id);
            abort_if(DB::table('client_decision_responses')->where('decision_id', $decision)
                ->whereIn('response', ['Approve', 'Reject'])->exists(),
                409, 'This decision already has a final response.');
            abort_if(DB::table('client_decision_clarifications')->where('decision_id', $decision)
                ->whereNull('replied_at')->exists(), 409, 'Please wait for Ravion Homes to answer your question.');
            if ($validated['response'] === 'Request Clarification') {
                $clarificationId = DB::table('client_decision_clarifications')->insertGetId([
                    'decision_id' => $decision, 'client_user_id' => $clientId,
                    'question' => $validated['comments'], 'client_ip_address' => $request->ip(),
                    'requested_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('client_decision_events')->insert([
                    'decision_id' => $decision, 'actor_guard' => 'client', 'actor_id' => $clientId,
                    'action' => 'clarification_requested',
                    'details' => json_encode(['clarification_id' => $clarificationId]),
                    'ip_address' => $request->ip(), 'created_at' => now(),
                ]);
                return;
            }
            $optionId = null;
            if ($validated['response'] === 'Approve') {
                $optionId = (int) $validated['option_id'];
                abort_unless(DB::table('client_decision_options')->where('decision_id', $decision)
                    ->where('id', $optionId)->exists(), 422, 'The selected option is invalid.');
            }
            $responseId = DB::table('client_decision_responses')->insertGetId([
                'decision_id' => $decision,
                'client_user_id' => $clientId,
                'option_id' => $optionId,
                'response' => $validated['response'],
                'comments' => $validated['comments'] ?? null,
                'ip_address' => $request->ip(),
                'responded_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('client_decisions')->where('id', $decision)
                ->update(['status' => 'Responded', 'updated_at' => now()]);
            DB::table('client_decision_events')->insert([
                'decision_id' => $decision,
                'actor_guard' => 'client',
                'actor_id' => $clientId,
                'action' => 'client_responded',
                'details' => json_encode(['response_id' => $responseId, 'response' => $validated['response'], 'option_id' => $optionId]),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });
        return $this->ok($validated['response'] === 'Request Clarification' ? 'Your clarification request has been sent to Ravion Homes.' : 'Your final response has been recorded successfully.', ['decision_id'=>$decision]);
    }

    public function preview(Request $request, Project $project, int $decision, int $file, ClientProjectAccess $access)
    {
        return $this->file($request,$project,$decision,$file,$access,true);
    }

    public function download(Request $request, Project $project, int $decision, int $file, ClientProjectAccess $access)
    {
        return $this->file($request,$project,$decision,$file,$access,false);
    }

    private function file(Request $request, Project $project, int $decision, int $file, ClientProjectAccess $access, bool $preview)
    {
        $clientId=$this->authorizeProject($request,$project,$access);
        abort_unless($this->visible((int)$project->id)->where('id',$decision)->exists(),404);
        $f=DB::table('client_decision_files')->where('decision_id',$decision)->where('id',$file)->first();
        abort_unless($f && $f->disk==='local' && Storage::disk('local')->exists($f->path),404);
        if ($preview) abort_unless(in_array($f->mime_type,['application/pdf','image/jpeg','image/png','image/webp'],true),415);
        DB::table('client_decision_events')->insert(['decision_id'=>$decision,'actor_guard'=>'client','actor_id'=>$clientId,
            'action'=>$preview?'client_preview':'client_download','details'=>json_encode(['file_id'=>$file]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        $response=Storage::disk('local')->response($f->path,$f->original_name,['Content-Type'=>$preview?$f->mime_type:'application/octet-stream',
            'X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"default-src 'none'; sandbox"],$preview?'inline':'attachment');
        $response->setPrivate(); $response->headers->set('Cache-Control','private, no-store, max-age=0');
        return $response;
    }
}
