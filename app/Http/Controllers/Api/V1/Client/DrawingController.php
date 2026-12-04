<?php
namespace App\Http\Controllers\Api\V1\Client;
use App\Http\Controllers\Controller;
use App\Services\ClientControl\ClientProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DrawingController extends Controller {
 private function ok(string $message,array $data) {
  return response()->json(['success'=>true,'message'=>$message,'data'=>$data])->header('Cache-Control','private, no-store');
 }
 private function publications(Request $r,int $project,ClientProjectAccess $access) {
  $client=$r->user('client_mobile'); abort_unless($client,401); $access->assertAllowed($client,$project);
  abort_unless(DB::table('projects')->where('id',$project)->exists(),404);
  return DB::table('client_drawing_publications as p')->join('client_drawings as d','d.id','=','p.drawing_id')->join('client_drawing_revisions as v',function($j){$j->on('v.id','=','p.revision_id')->on('v.drawing_id','=','d.id');})->where('d.project_id',$project)->whereColumn('p.active_drawing_id','d.id')->whereNull('p.ended_at')->whereNull('d.archived_at')->where('v.status','Published')->select('p.*');
 }

 private function item(object $p, int $client): array {
  $snapshot=json_decode($p->snapshot,true,512,JSON_THROW_ON_ERROR);
  $metadata=[];
  foreach(['drawing_number','category','type','purpose','title','revision_reference','drawing_date','block','floor','location','client_description'] as $key) {
   $metadata[$key]=$snapshot[$key]??null;
  }
  $response=DB::table('client_drawing_responses')->where('publication_id',$p->id)->where('client_user_id',$client)->first(['response','remarks','responded_at']);
  $files=DB::table('client_drawing_files')->where('revision_id',$p->revision_id)->orderBy('id')->get();
  $original=$files->firstWhere('kind','original');
  $preview=in_array($original?->mime_type,['application/pdf','image/jpeg','image/png'],true)?$original:$files->firstWhere('kind','preview');
  $describe=fn($f)=>$f?['filename'=>$f->original_filename,'mime_type'=>$f->mime_type,'size_bytes'=>(int)$f->file_size]:null;
  return ['id'=>(int)$p->id,'metadata'=>$metadata,'published_at'=>$p->published_at,'client_approval_required'=>(bool)$p->client_approval_required,'client_download_allowed'=>(bool)$p->client_download_allowed,'client_approval_due_date'=>$p->client_approval_due_date,'response'=>$response,'preview'=>$describe($preview),'download'=>$p->client_download_allowed?$describe($original):null];
 }
 public function index(Request $r,int $project,ClientProjectAccess $access) {
  $rows=$this->publications($r,$project,$access)->orderByDesc('p.published_at')->orderByDesc('p.id')->paginate(15);
  return $this->ok('Published drawings retrieved.',['project_id'=>$project,'drawings'=>array_map(fn($p)=>$this->item($p,(int)$r->user('client_mobile')->id),$rows->items()),'pagination'=>['current_page'=>$rows->currentPage(),'last_page'=>$rows->lastPage(),'per_page'=>$rows->perPage(),'total'=>$rows->total()]]);
 }
 public function show(Request $r,int $project,int $publication,ClientProjectAccess $access) {
  $p=$this->publications($r,$project,$access)->where('p.id',$publication)->first(); abort_unless($p,404);
  return $this->ok('Published drawing retrieved.',['project_id'=>$project,'drawing'=>$this->item($p,(int)$r->user('client_mobile')->id)]);
 }
 public function respond(Request $r,int $project,int $publication,ClientProjectAccess $access) {
  $client=$r->user('client_mobile'); abort_unless($client,401); $access->assertAllowed($client,$project);
  $data=$r->validate(['response'=>'required|in:Approved,Changes Requested','remarks'=>'nullable|string|max:5000|required_if:response,Changes Requested','confirm_response'=>'accepted']);
  DB::transaction(function() use($r,$project,$publication,$access,$client,$data){
   $candidate=$this->publications($r,$project,$access)->where('p.id',$publication)->first(); abort_unless($candidate,404);
   $drawing=DB::table('client_drawings')->where('id',$candidate->drawing_id)->where('project_id',$project)->lockForUpdate()->first(); abort_unless($drawing && !$drawing->archived_at,409);
   $p=DB::table('client_drawing_publications')->where('id',$publication)->where('active_drawing_id',$drawing->id)->whereNull('ended_at')->lockForUpdate()->first();
   abort_unless($p && $p->client_approval_required,409,'This publication is not accepting responses.');
   abort_unless(DB::table('client_drawing_revisions')->where('id',$p->revision_id)->where('drawing_id',$drawing->id)->where('status','Published')->exists(),409);
   $now=now();
   $grant=DB::table('client_project_grants')->where('client_user_id',$client->id)->where('project_id',$project)->where('status','Approved')->whereNotNull('approved_at')->whereNull('revoked_at')->where(fn($q)=>$q->whereNull('starts_at')->orWhere('starts_at','<=',$now))->whereNotNull('expires_at')->where('expires_at','>',$now)->orderByDesc('id')->lockForUpdate()->first();
   abort_unless($grant,403); $access->assertAllowed($client,$project);
   abort_if(DB::table('client_drawing_responses')->where('publication_id',$p->id)->where('client_user_id',$client->id)->exists(),409,'You have already responded to this publication.');
   $id=DB::table('client_drawing_responses')->insertGetId(['publication_id'=>$p->id,'client_user_id'=>$client->id,'grant_id'=>$grant->id,'response'=>$data['response'],'remarks'=>$data['remarks']??null,'ip_address'=>$r->ip(),'responded_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
   DB::table('client_drawing_events')->insert(['drawing_id'=>$drawing->id,'revision_id'=>$p->revision_id,'actor_guard'=>'client','actor_id'=>$client->id,'action'=>'client_response','details'=>json_encode(['publication_id'=>$p->id,'response_id'=>$id,'response'=>$data['response']],JSON_THROW_ON_ERROR),'ip_address'=>$r->ip(),'created_at'=>$now]);
  },3);
  return $this->ok('Your drawing response has been recorded.', ['publication_id'=>$publication]);
 }

 public function preview(Request $r,int $project,int $publication,ClientProjectAccess $access) { return $this->file($r,$project,$publication,'preview',$access); }
 public function download(Request $r,int $project,int $publication,ClientProjectAccess $access) { return $this->file($r,$project,$publication,'download',$access); }
 private function file(Request $r,int $project,int $publication,string $mode,ClientProjectAccess $access) {
  $p=$this->publications($r,$project,$access)->where('p.id',$publication)->first(); abort_unless($p,404);
  if($mode==='download') { abort_unless($p->client_download_allowed,403); }
  $files=DB::table('client_drawing_files')->where('revision_id',$p->revision_id)->orderBy('id')->get();
  $f=$files->firstWhere('kind','original');
  if($mode==='preview' && !in_array($f?->mime_type,['application/pdf','image/jpeg','image/png'],true)) { $f=$files->firstWhere('kind','preview'); }
  abort_unless($f && $f->disk==='local' && Storage::disk('local')->exists($f->storage_path),404);
  if($mode==='preview') { abort_unless(in_array($f->mime_type,['application/pdf','image/jpeg','image/png'],true),404); }
  DB::table('client_drawing_events')->insert(['drawing_id'=>$p->drawing_id,'revision_id'=>$p->revision_id,'actor_guard'=>'client','actor_id'=>$r->user('client_mobile')->id,'action'=>'client_'.$mode,'details'=>json_encode(['publication_id'=>$p->id,'file_id'=>$f->id],JSON_THROW_ON_ERROR),'ip_address'=>$r->ip(),'created_at'=>now()]);
  $response=Storage::disk('local')->response($f->storage_path,$f->original_filename,['Content-Type'=>$mode==='preview'?$f->mime_type:'application/octet-stream','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"default-src 'none'; sandbox"],$mode==='preview'?'inline':'attachment');
  $response->setPrivate(); $response->headers->set('Cache-Control','private, no-store, max-age=0');
  return $response;
 }
}
