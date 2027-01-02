<?php

namespace App\Support;

use App\Models\AccountBill;

/**
 * While the modules are being tested, entries in Accounts and HR can be changed and deleted at any stage.
 * It is switched on with ACCOUNTS_TESTING_MODE=true in the .env file of a test computer and is never on at the live site.
 */
class TestingMode
{
    public static function on(): bool
    {
        return config('accounts.testing_mode') === true && ! app()->isProduction() && ! self::isLiveSite();
    }

    /** The address of the live site, whatever its .env file says about the environment. */
    private static function isLiveSite(): bool
    {
        $live = strtolower(config('accounts.live_site'));

        return in_array($live, [strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)), strtolower(request()->getHost())], true);
    }

    /** Where an entry is corrected. Wages of a week and entries from Odoo are deleted and made again. */
    public static function editUrl(AccountBill $bill): ?string
    {
        if ($bill->status === 'Cancelled' || $bill->labour_register_id || $bill->odoo_entry_id) {
            return null;
        }
        $receipt = $bill->receipts->first()?->id ?? $bill->charges->first()?->material_received_id;

        return $receipt ? route('material-received.show', $receipt).'#bill' : route('accounts.bills.edit', $bill);
    }

    /** What is asked before a bill is deleted: everything that goes with it. */
    public static function question(AccountBill $bill): string
    {
        $active = $bill->status !== 'Cancelled';

        return collect([
            "Delete {$bill->number}, {$bill->payee_name}, ".rupees($bill->amount).'?',
            $bill->approval !== 'Not needed' ? 'Its approval goes with it.' : null,
            (float) $bill->paid_amount > 0 ? 'What was paid on it goes with it too.' : null,
            $active && $bill->labour_register_id ? 'All bills of this week are deleted, and its Labour Payment Register can be corrected again.' : null,
            $active && $bill->odoo_entry_id ? 'Its entry in Odoo History goes back to "To sort", with every bill made from it.' : null,
            $active && $bill->employee_id ? 'The salary can be sent again.' : null,
            $active && $bill->kind === AccountBill::VENDOR && $bill->receipts->isNotEmpty() ? 'The bill of the delivery can be entered again.' : null,
            $active && $bill->charges->isNotEmpty() ? 'The charge is taken off the delivery.' : null,
        ])->filter()->implode(' ');
    }
}
