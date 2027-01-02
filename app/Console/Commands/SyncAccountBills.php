<?php

namespace App\Console\Commands;

use App\Models\MaterialReceived;
use App\Services\AccountsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Run once after installing Accounts: bills entered on receipts before it existed go into the list of bills to pay. */
class SyncAccountBills extends Command
{
    protected $signature = 'accounts:sync-bills';

    protected $description = 'Put the vendor bills already entered on Material Received into Accounts';

    public function handle(AccountsService $accounts): int
    {
        $count = 0;

        foreach (MaterialReceived::acrossProjects()->whereNotNull('grand_total')->whereNull('account_bill_id')->orderBy('id')->pluck('id') as $id) {
            try {
                DB::transaction(fn () => $accounts->syncReceipt(MaterialReceived::acrossProjects()->findOrFail($id)));
                $count++;
            } catch (ValidationException $exception) {
                $this->warn("Receipt {$id}: ".$exception->getMessage());
            }
        }

        $this->info("{$count} receipts put into Accounts.");

        return self::SUCCESS;
    }
}
