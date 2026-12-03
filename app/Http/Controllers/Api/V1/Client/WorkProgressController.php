<?php
namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Services\ClientControl\ClientProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class WorkProgressController extends Controller
{
    public function show(Request $request, int $project, ClientProjectAccess $access): JsonResponse
    {
        $access->assertAllowed($request->user('client_mobile'), $project);
        abort_unless(DB::table('projects')->where('id', $project)->exists(), 404);
        $snapshot = DB::table('client_work_progress_snapshots')->where('project_id', $project)
            ->where('status', 'published')->whereNotNull('published_at')->orderByDesc('revision')
            ->first(['revision', 'published_at', 'overall_completion_percentage', 'stage_snapshot']);
        $progress = null;
        if ($snapshot) {
            $stages = json_decode($snapshot->stage_snapshot, true, 512, JSON_THROW_ON_ERROR);
            abort_unless(is_array($stages) && array_is_list($stages), 500);
            $progress = [
                'revision' => (int) $snapshot->revision,
                'published_at' => $snapshot->published_at,
                'overall_completion_percentage' => $this->percentage($snapshot->overall_completion_percentage),
                'stages' => array_map(function ($stage) {
                    abort_unless(is_array($stage) && isset($stage['tasks']) && is_array($stage['tasks']) && array_is_list($stage['tasks']), 500);
                    return array_merge($this->item($stage), ['tasks' => array_map(fn ($task) => $this->item($task), $stage['tasks'])]);
                }, $stages),
            ];
        }
        return response()->json(['success' => true, 'message' => 'Published work progress retrieved.', 'data' => ['project_id' => $project, 'progress' => $progress]])
            ->header('Cache-Control', 'no-store, private');
    }

    private function percentage($value): float
    {
        abort_unless(is_numeric($value) && is_finite((float) $value) && (float) $value >= 0 && (float) $value <= 100, 500);
        return (float) $value;
    }

    private function item(array $item): array
    {
        abort_unless(isset($item['name'], $item['weightage'], $item['completion_percentage']) && is_string($item['name']) && is_numeric($item['weightage']) && is_finite((float) $item['weightage']), 500);
        return ['name' => $item['name'], 'weightage' => (float) $item['weightage'], 'completion_percentage' => $this->percentage($item['completion_percentage'])];
    }
}
