<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ClientControl\ClientProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class DocumentController extends Controller
{
    private function client(Request $request)
    {
        $client = $request->user('client_mobile');
        abort_unless($client, 401);
        return $client;
    }

    private function visibilityQuery($query, $client, int $projectId, ClientProjectAccess $access)
    {
        $roles = $access->grants($client, $projectId)->pluck('role')->all();
        $visible = array_values(array_unique(array_merge(['All'], $roles)));
        if (in_array('Owner/Decision Maker', $roles, true)) {
            $visible[] = 'Owner'; // Legacy vault visibility alias.
        }
        return $query->whereIn('d.visibility_role', $visible);
    }

    private function publishedQuery(int $projectId)
    {
        return DB::table('client_vault_documents as d')
            ->join('client_vault_document_versions as v', function ($join) {
                $join->on('v.id', '=', 'd.published_version_id')
                     ->on('v.document_id', '=', 'd.id');
            })
            ->join('client_vault_categories as c', 'c.id', '=', 'd.category_id')
            ->where('d.project_id', $projectId)
            ->where('d.status', 'Published')
            ->whereNull('d.withdrawn_at')
            ->whereNotNull('d.published_version_id')
            ->where('v.status', 'Published')
            ->whereNotNull('v.published_at');
    }

    private const INLINE_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    private function metadataQuery($query)
    {
        return $query->select('d.id', 'd.document_number', 'd.title', 'd.description', 'd.visibility_role',
            'c.name as category_name', 'v.revision', 'v.original_filename', 'v.file_size', 'v.mime_type', 'v.published_at');
    }

    private function metadata($row): array
    {
        return (array) $row + ['preview_available' => in_array(strtolower((string) $row->mime_type), self::INLINE_TYPES, true), 'download_allowed' => true];
    }

    private function json(string $message, array $data)
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function index(Request $request, Project $project, ClientProjectAccess $access)
    {
        $client = $this->client($request);
        $access->assertAllowed($client, (int) $project->id);
        $query = $this->visibilityQuery($this->publishedQuery((int) $project->id), $client, (int) $project->id, $access);
        $page = $this->metadataQuery($query)->orderBy('c.sort_order')->orderBy('d.title')->orderBy('d.id')->paginate(15);
        return $this->json('Published documents retrieved.', [
            'project_id' => (int) $project->id,
            'documents' => array_map(fn($row) => $this->metadata($row), $page->items()),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, Project $project, int $document, ClientProjectAccess $access)
    {
        $client = $this->client($request);
        $access->assertAllowed($client, (int) $project->id);
        $query = $this->visibilityQuery($this->publishedQuery((int) $project->id), $client, (int) $project->id, $access);
        $row = $this->metadataQuery($query)->where('d.id', $document)->first();
        abort_unless($row, 404);
        return $this->json('Published document retrieved.', ['project_id' => (int) $project->id, 'document' => $this->metadata($row)]);
    }

    /**
     * Resolve only the currently published revision, after checking the client's
     * current project grant and visibility. Never use a user-supplied file path.
     */
    private function authorizedPublishedFile(Request $request, Project $project, int $document, ClientProjectAccess $access)
    {
        $client = $this->client($request);
        $access->assertAllowed($client, (int) $project->id);

        $row = $this->visibilityQuery(
            $this->publishedQuery((int) $project->id),
            $client,
            (int) $project->id,
            $access
        )->where('d.id', $document)
         ->select('d.id', 'v.id as version_id', 'v.disk', 'v.storage_path',
                  'v.original_filename', 'v.mime_type', 'v.revision')
         ->first();

        abort_unless($row, 404);
        abort_unless(
            $row->disk === 'local'
            && is_string($row->storage_path)
            && Storage::disk('local')->exists($row->storage_path),
            404
        );

        // Optional revision pin prevents a stale screen opening a newly published file.
        $request->validate(['revision' => 'sometimes|required|integer|min:1']);
        abort_if($request->has('revision') && $request->integer('revision') !== (int) $row->revision, 409, 'Document revision changed. Refresh and retry.');
        return [$client, $row];
    }

    private function auditFileAccess(Request $request, Project $project, $client, $row, string $action): void
    {
        DB::table('client_audit_events')->insert([
            'project_id' => $project->id,
            'actor_type' => 'client',
            'actor_id' => $client->id,
            'action' => $action,
            'subject_type' => 'client_vault_document',
            'subject_id' => $row->id,
            'metadata' => json_encode(['version_id' => $row->version_id]),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    public function preview(Request $request, Project $project, int $document, ClientProjectAccess $access)
    {
        [$client, $row] = $this->authorizedPublishedFile($request, $project, $document, $access);

        abort_unless(in_array(strtolower((string) $row->mime_type), self::INLINE_TYPES, true), 415);
        $this->auditFileAccess($request, $project, $client, $row, 'vault.client_preview');
        return $this->fileResponse($row, false);
    }

    public function download(Request $request, Project $project, int $document, ClientProjectAccess $access)
    {
        [$client, $row] = $this->authorizedPublishedFile($request, $project, $document, $access);
        $this->auditFileAccess($request, $project, $client, $row, 'vault.client_download');
        return $this->fileResponse($row, true);
    }

    private function fileResponse($row, bool $download)
    {
        $name = basename(str_replace(chr(92), '/', $row->original_filename));
        $name = preg_replace('/[[:cntrl:]]/', '_', $name) ?: 'document';
        $response = Storage::disk('local')->response($row->storage_path, $name, [
            'Content-Type' => $download ? 'application/octet-stream' : strtolower((string) $row->mime_type),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $download ? 'attachment' : 'inline');
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        return $response;
    }
}
