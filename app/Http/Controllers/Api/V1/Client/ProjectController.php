<?php
namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ClientControl\ClientProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    public function index(Request $request, ClientProjectAccess $access): JsonResponse
    {
        $client = $request->user('client_mobile');
        $projects = Project::query()->whereIn('id', $access->grants($client)->select('project_id'))
            ->select('id', 'project_code', 'project_name')->orderBy('project_name')->get();
        return $this->success(['projects' => $projects->map(fn ($project) => $this->summary($project))]);
    }

    public function show(Request $request, int $project, ClientProjectAccess $access): JsonResponse
    {
        $access->assertAllowed($request->user('client_mobile'), $project);
        $record = Project::query()->select('id', 'project_code', 'project_name')->findOrFail($project);
        return $this->success(['project' => $this->summary($record)]);
    }

    public function dashboard(Request $request, int $project, ClientProjectAccess $access): JsonResponse
    {
        return $this->show($request, $project, $access);
    }

    private function summary(Project $project): array
    {
        $snapshot = DB::table('client_work_progress_snapshots')->where('project_id', $project->id)
            ->where('status', 'published')->whereNotNull('published_at')->orderByDesc('revision')
            ->first(['overall_completion_percentage', 'revision', 'published_at']);
        $value = $snapshot?->overall_completion_percentage;
        $percentage = is_numeric($value) && (float) $value >= 0 && (float) $value <= 100 ? (float) $value : null;
        return ['id' => $project->id, 'name' => $project->project_name, 'code' => $project->project_code,
            'progress_percentage' => $percentage, 'revision' => $snapshot?->revision,
            'published_at' => $snapshot?->published_at];
    }

    private function success(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Project information retrieved.', 'data' => $data])
            ->header('Cache-Control', 'no-store, private');
    }
}
