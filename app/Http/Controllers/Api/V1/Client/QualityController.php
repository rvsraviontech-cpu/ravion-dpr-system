<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Services\ClientControl\ClientProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class QualityController extends Controller
{
    private function authorizeProject(Request $request, int $project, ClientProjectAccess $access): void
    {
        $client = $request->user('client_mobile');
        abort_unless($client && $access->allowed($client, $project), 403);
        abort_unless(DB::table('projects')->where('id', $project)->exists(), 404);
    }

    private function published(int $projectId)
    {
        return DB::table('client_quality_test_results as r')
            ->join('client_quality_project_tests as pt', 'pt.id', '=', 'r.project_test_id')
            ->join('client_quality_test_masters as m', 'm.id', '=', 'pt.test_master_id')
            ->where('pt.project_id', $projectId)
            ->where('r.status', 'Approved')
            ->whereNotNull('r.published_at')
            ->whereNull('r.withdrawn_at')
            ->select('r.id', 'r.attempt_no', 'r.tested_on', 'r.result', 'r.observations',
                'r.published_at', 'pt.location_label', 'pt.stage_label',
                'm.code as test_code', 'm.name as test_name', 'm.category');
    }

    public function index(Request $request, int $project, ClientProjectAccess $access)
    {
        $this->authorizeProject($request, $project, $access);
        $results = $this->published($project)->orderByDesc('r.published_at')->orderByDesc('r.id')->paginate(15);
        return response()->json(['success' => true, 'message' => 'Published quality results retrieved.', 'data' => ['project_id' => $project, 'results' => $results->items(), 'pagination' => ['current_page' => $results->currentPage(), 'last_page' => $results->lastPage(), 'per_page' => $results->perPage(), 'total' => $results->total()]]])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $project, int $result, ClientProjectAccess $access)
    {
        $this->authorizeProject($request, $project, $access);
        $report = $this->published($project)->where('r.id', $result)->first();
        abort_unless($report, 404);
        $evidence = DB::table('client_quality_result_evidence')
            ->where('result_id', $report->id)
            ->select('id', 'original_name', 'mime_type', 'size_bytes')
            ->orderBy('id')->get();
        return response()->json(['success' => true, 'message' => 'Published quality result retrieved.', 'data' => ['project_id' => $project, 'report' => $report, 'evidence' => $evidence]])->header('Cache-Control', 'private, no-store');
    }

    public function evidence(Request $request, int $project, int $result, int $evidence, ClientProjectAccess $access)
    {
        $this->authorizeProject($request, $project, $access);
        abort_unless($this->published($project)->where('r.id', $result)->exists(), 404);
        $file = DB::table('client_quality_result_evidence')
            ->where('result_id', $result)->where('id', $evidence)->first();
        abort_unless($file, 404);
        // QA evidence is stored privately. Never redirect to a public storage URL.
        abort_unless(in_array($file->disk, ['local'], true), 404);
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        abort_unless(in_array($file->mime_type, ['application/pdf','image/jpeg','image/png','image/webp'], true), 404);
        $response = response()->file(Storage::disk('local')->path($file->path), [
    'Content-Type' => $file->mime_type,
    'Content-Disposition' => 'inline; filename="quality-evidence-'. $file->id .'"',
    'X-Content-Type-Options' => 'nosniff',
    'Content-Security-Policy' => "default-src 'none'; sandbox",
]);

$response->setPrivate();
$response->headers->set('Cache-Control', 'private, no-store, max-age=0');

return $response;
    }
}
