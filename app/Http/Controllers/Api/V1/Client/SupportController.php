<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ClientControl\ClientProjectAccess;
use App\Services\ClientControl\SupportCommunication as SC;
use App\Services\ClientControl\SupportNotifications as SN;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class SupportController extends Controller
{
    private function grant(Request $r, Project $project, ClientProjectAccess $access, bool $lock = false)
    {
        $client = $r->user('client_mobile');
        abort_unless($client, 401);
        $access->assertAllowed($client, (int) $project->id);
        $q = $access->grants($client, (int) $project->id)->orderByDesc('id');
        if ($lock) { $q->lockForUpdate(); }
        $grant = $q->first();
        abort_unless($grant, 403);
        return $grant;
    }

    private function tickets(Request $r, Project $project)
    {
        return DB::table('client_support_tickets as t')
            ->join('client_support_categories as c', 'c.id', '=', 't.category_id')
            ->where('t.project_id', $project->id)->where('t.client_user_id', $r->user('client_mobile')->id)
            ->select('t.id', 't.ticket_number', 't.subject', 't.status', 't.priority', 't.request_type', 't.created_at', 't.last_activity_at', 't.expected_resolution_date', 'c.name as category');
    }

    private function json(string $message, array $data, int $status = 200)
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status)
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    private function item(object $t): array
    {
        return (array) $t + ['can_reply' => in_array($t->status, ['Open', 'In Progress', 'Awaiting Client'], true)];
    }

    public function index(Request $r, Project $project, ClientProjectAccess $access)
    {
        $this->grant($r, $project, $access);
        $filters = $r->validate(['status' => 'nullable|in:Open,In Progress,Awaiting Client,Resolved,Closed', 'search' => 'nullable|string|max:255', 'page' => 'sometimes|integer|min:1']);
        $q = $this->tickets($r, $project);
        $counts = (clone $q)->select('t.status', DB::raw('count(*) as total'))->groupBy('t.status')->pluck('total', 'status');
        if (!empty($filters['status'])) { $q->where('t.status', $filters['status']); }
        if (!empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $q->where(fn ($q) => $q->where('t.subject', 'like', $term)->orWhere('t.ticket_number', 'like', $term));
        }
        $page = $q->orderByDesc('t.last_activity_at')->orderByDesc('t.id')->paginate(20);
        return $this->json('Support tickets retrieved.', ['project_id' => (int) $project->id,
            'tickets' => $page->getCollection()->map(fn ($t) => $this->item($t))->values(),
            'counts' => (object) $counts->map(fn ($n) => (int) $n)->all(),
            'categories' => DB::table('client_support_categories')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name']),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function show(Request $r, Project $project, int $ticket, ClientProjectAccess $access)
    {
        $this->grant($r, $project, $access);
        $t = $this->tickets($r, $project)->where('t.id', $ticket)->first();
        abort_unless($t, 404);
        $messages = DB::table('client_support_messages')->where('ticket_id', $ticket)->where('visibility', 'Public')->orderBy('id')->get(['id', 'client_user_id', 'body', 'created_at']);
        $attachments = SC::attachments($messages);
        $rows = $messages->map(fn ($m) => ['id' => (int) $m->id, 'author' => $m->client_user_id ? 'Client' : 'Ravion Homes', 'body' => $m->body, 'created_at' => $m->created_at,
            'attachments' => ($attachments->get($m->id) ?? collect())->map(fn ($a) => ['id' => (int) $a->id, 'original_filename' => $a->original_filename, 'mime_type' => $a->mime_type, 'file_size' => (int) $a->file_size])->values()]);
        return $this->json('Support ticket retrieved.', ['project_id' => (int) $project->id, 'ticket' => $this->item($t) + ['messages' => $rows]]);
    }

    public function store(Request $r, Project $project, ClientProjectAccess $access)
    {
        $this->grant($r, $project, $access);
        $data = $r->validate(['category_id' => ['required', 'integer', Rule::exists('client_support_categories', 'id')->where('is_active', true)], 'subject' => 'required|string|max:255', 'request_type' => 'required|in:Request,Issue,Clarification,Complaint,Information,Other', 'priority' => 'required|in:Normal,High,Urgent'] + SC::rules());
        $paths = [];
        try {
            $id = DB::transaction(function () use ($r, $project, $access, $data, &$paths) {
                $p = Project::query()->lockForUpdate()->findOrFail($project->id);
                $g = $this->grant($r, $p, $access, true);
                abort_unless(DB::table('client_support_categories')->where('id', $data['category_id'])->where('is_active', true)->lockForUpdate()->first(), 422, 'Category is no longer available.');
                $now = now(); $year = $now->year;
                DB::table('client_support_sequences')->insertOrIgnore(['division_code' => 'RH', 'year' => $year, 'last_number' => 0, 'created_at' => $now, 'updated_at' => $now]);
                $seq = DB::table('client_support_sequences')->where('division_code', 'RH')->where('year', $year)->lockForUpdate()->first();
                $n = $seq->last_number + 1;
                DB::table('client_support_sequences')->where('id', $seq->id)->update(['last_number' => $n, 'updated_at' => $now]);
                $id = DB::table('client_support_tickets')->insertGetId(['ticket_number' => sprintf('RH-SUP-%d-%06d', $year, $n), 'project_id' => $p->id, 'category_id' => $data['category_id'], 'client_user_id' => $g->client_user_id, 'grant_id' => $g->id, 'assigned_to' => $p->assigned_pmo_id, 'subject' => $data['subject'], 'request_type' => $data['request_type'], 'priority' => $data['priority'], 'status' => 'Open', 'last_activity_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
                SC::save($r, (object) ['id' => $id, 'project_id' => $p->id], 'Public', ['client_user_id' => $g->client_user_id], $data['body'], $r->file('attachments', []), $paths);
                DB::table('client_support_events')->insert(['ticket_id' => $id, 'project_id' => $p->id, 'client_user_id' => $g->client_user_id, 'action' => 'ticket_created', 'details' => json_encode(['assigned_to' => $p->assigned_pmo_id], JSON_THROW_ON_ERROR), 'ip_address' => $r->ip(), 'created_at' => $now]);
                SN::send($id, 'New support ticket');
                return $id;
            });
        } catch (\Throwable $e) { SC::cleanup($paths); throw $e; }
        return $this->json('Your request has been submitted.', ['ticket_id' => (int) $id], 201);
    }

    public function reply(Request $r, Project $project, int $ticket, ClientProjectAccess $access)
    {
        $this->grant($r, $project, $access);
        $data = $r->validate(SC::rules()); $paths = [];
        try {
            DB::transaction(function () use ($r, $project, $ticket, $access, $data, &$paths) {
                $g = $this->grant($r, $project, $access, true);
                $t = DB::table('client_support_tickets')->where('project_id', $project->id)->where('client_user_id', $g->client_user_id)->where('id', $ticket)->lockForUpdate()->first();
                abort_unless($t, 404);
                abort_unless(in_array($t->status, ['Open', 'In Progress', 'Awaiting Client'], true), 422, 'This ticket is not open for replies.');
                SC::save($r, $t, 'Public', ['client_user_id' => $g->client_user_id], $data['body'], $r->file('attachments', []), $paths);
                SN::send($ticket, 'Client replied to support ticket');
            });
        } catch (\Throwable $e) { SC::cleanup($paths); throw $e; }
        return $this->json('Reply sent.', ['ticket_id' => $ticket]);
    }

    public function attachment(Request $r, Project $project, int $ticket, int $attachment, ClientProjectAccess $access)
    {
        $this->grant($r, $project, $access);
        abort_unless($this->tickets($r, $project)->where('t.id', $ticket)->exists(), 404);
        $response = SC::download($ticket, $attachment, true);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        return $response;
    }
}
