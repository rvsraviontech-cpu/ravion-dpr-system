<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Services\ClientControl\ClientProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function show(Request $request, int $project, ClientProjectAccess $access): JsonResponse
    {
        $access->assertAllowed($request->user('client_mobile'), $project, ['Owner/Decision Maker', 'Finance Viewer']);
        abort_unless(DB::table('projects')->where('id', $project)->exists(), 404);
        $contract = DB::table('client_payment_contracts')->where('project_id', $project)->first(['id']);
        $publication = $contract ? DB::table('client_payment_publications')
            ->where('contract_id', $contract->id)->where('status', 'published')
            ->whereNotNull('published_at')->whereNull('withdrawn_at')->orderByDesc('revision')
            ->first(['revision', 'published_at', 'client_safe_snapshot']) : null;
        $statement = null;
        if ($publication) {
            $snapshot = json_decode($publication->client_safe_snapshot, true, 512, JSON_THROW_ON_ERROR);
            abort_unless(is_array($snapshot), 500);
            $statement = ['revision' => (int) $publication->revision, 'published_at' => $publication->published_at];
            foreach (['agreement_amount', 'approved_variations', 'total_agreed', 'total_received', 'total_outstanding'] as $field) {
                $statement[$field] = $this->money($snapshot[$field] ?? null);
            }
            $statement['published_date'] = $this->date($snapshot['published_date'] ?? null);
            $statement['stages'] = array_map(function (array $stage): array {
                abort_unless(is_string($stage['name'] ?? null) && is_string($stage['type'] ?? null) && array_key_exists('percentage', $stage), 500);
                return [
                    'id' => $this->id($stage['id'] ?? null),
                    'name' => $stage['name'], 'type' => $stage['type'],
                    'percentage' => $stage['percentage'] === null ? null : $this->number($stage['percentage']),
                    'amount' => $this->money($stage['amount'] ?? null),
                    'received' => $this->money($stage['received'] ?? null),
                    'balance' => $this->money($stage['balance'] ?? null),
                    'expected_date' => $this->date($stage['expected_date'] ?? null),
                ];
            }, $this->rows($snapshot['stages'] ?? null));
            $statement['receipts'] = array_map(function (array $receipt): array {
                return [
                    'date' => $this->date($receipt['date'] ?? null),
                    'milestone_id' => ($receipt['milestone_id'] ?? null) === null ? null : $this->id($receipt['milestone_id']),
                    'amount' => $this->money($receipt['amount'] ?? null),
                ];
            }, $this->rows($snapshot['receipts'] ?? null));
        }
        return response()->json(['success' => true, 'message' => 'Published payment statement retrieved.', 'data' => ['project_id' => $project, 'statement' => $statement]])
            ->header('Cache-Control', 'no-store, private');
    }

    private function number(mixed $value): float
    {
        abort_unless(is_numeric($value) && is_finite((float) $value), 500);
        return (float) $value;
    }

    private function money(mixed $value): string
    {
        return number_format($this->number($value), 2, '.', '');
    }

    private function id(mixed $value): int
    {
        abort_unless(filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 500);
        return (int) $value;
    }

    private function date(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        abort_unless(is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1, 500);
        return $value;
    }

    private function rows(mixed $value): array
    {
        abort_unless(is_array($value) && array_is_list($value), 500);
        return $value;
    }
}
