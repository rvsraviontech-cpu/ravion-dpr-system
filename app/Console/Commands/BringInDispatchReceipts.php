<?php

namespace App\Console\Commands;

use App\Models\MaterialDispatchReceipt;
use App\Models\MaterialReceived;
use App\Services\MaterialReceiptService;
use Illuminate\Console\Command;

class BringInDispatchReceipts extends Command
{
    protected $signature = 'materials:bring-in-dispatch-receipts {--save : Create the records; without it they are only listed}';

    protected $description = 'Bring dispatch receipts confirmed on the older screen into Material Received, for PMO approval';

    public function handle(MaterialReceiptService $receipts): int
    {
        $missing = MaterialDispatchReceipt::query()
            ->where('status', MaterialDispatchReceipt::STATUS_RECEIVED)
            ->whereNotIn('id', MaterialReceived::acrossProjects()->whereNotNull('material_dispatch_receipt_id')->select('material_dispatch_receipt_id'))
            ->with('items')
            ->orderBy('id')
            ->get();

        if ($missing->isEmpty()) {
            $this->info('Nothing to bring in.');

            return self::SUCCESS;
        }

        $this->table(['Receipt', 'Dispatch', 'Site', 'Date', 'Materials', 'New record'], $missing->map(fn (MaterialDispatchReceipt $receipt): array => [
            $receipt->receipt_number,
            $receipt->dispatch_number,
            $receipt->project_name,
            $receipt->receipt_date?->format('d M Y'),
            $receipt->items->count(),
            $this->option('save') ? $receipts->bringInOldDispatchReceipt($receipt)->receipt_number : '-',
        ])->all());

        $this->info($this->option('save')
            ? $missing->count().' brought in as Submitted. They count as stock once PMO approves them.'
            : 'Nothing was saved. Run again with --save to bring them in.');

        return self::SUCCESS;
    }
}
