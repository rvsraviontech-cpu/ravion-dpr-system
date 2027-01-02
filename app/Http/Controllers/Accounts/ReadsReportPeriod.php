<?php

namespace App\Http\Controllers\Accounts;

use App\Services\ItemPriceService;
use Illuminate\Http\Request;

/** The dates of an Accounts report, and the usual choices beside them. */
trait ReadsReportPeriod
{
    /** @return array{string, string} */
    private function period(Request $request, string $from): array
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $to = $data['to'] ?? today()->format('Y-m-d');

        return [$data['from'] ?? min($from, $to), $to];
    }

    /** @return array<string, array{string, string}> */
    private function periods(): array
    {
        $today = today();
        $year = $today->copy()->subMonthsNoOverflow(3)->year;

        return array_map(fn (array $dates): array => array_map(fn ($date): string => is_string($date) ? $date : $date->format('Y-m-d'), $dates), [
            'This month' => [$today->copy()->startOfMonth(), $today],
            'Last month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'This financial year' => [$year.'-04-01', $today],
            'All dates' => [min(ItemPriceService::firstBillDate(), $today->format('Y-m-d')), $today],
        ]);
    }
}
