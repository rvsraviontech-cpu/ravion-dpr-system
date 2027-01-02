<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\AccountSetting;
use App\Models\VendorRelease;
use App\Services\AccountsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The CEO decides how much each vendor gets now: by vendor, by bill, or one amount shared over all. */
class VendorReleaseController extends Controller
{
    public const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function __construct(private AccountsService $accounts) {}

    public function index(): View
    {
        $bills = AccountBill::query()->unpaid()->where('kind', AccountBill::VENDOR)
            ->with(['project', 'files', 'receipts.photos', 'receipts.items.unit'])->get()
            // The order in which money is shared out: urgent first, then the oldest due date.
            ->sortBy(fn (AccountBill $bill): string => ($bill->urgent_at ? '0' : '1').$bill->due_date->format('Y-m-d').str_pad((string) $bill->id, 12, '0', STR_PAD_LEFT))->values();

        $vendors = $bills->groupBy('payee_key')->map(fn ($own): array => [
            'name' => $own->first()->payee_name,
            'owed' => round($own->sum('balance'), 2),
            'left' => round($own->sum('to_release'), 2),
            'due' => $own->where('to_release', '>', 0)->min('due_date'),
            'ready' => round($own->sum('payable_now'), 2),
            'back' => $own->filter(fn (AccountBill $bill): bool => $bill->approval === 'Approved' && $bill->payable_now > 0)->pluck('id'),
            'overdue' => round($own->filter(fn (AccountBill $bill): bool => $bill->due_date->lt(today()))->sum('to_release'), 2),
            'urgent' => $own->whereNotNull('urgent_at')->where('to_release', '>', 0)->isNotEmpty(),
            'bills' => $own->where('to_release', '>', 0)->values(),
        ]);

        return view('accounts.releases', [
            'vendors' => $vendors->where('left', '>', 0)->sortBy(fn (array $vendor): array => [$vendor['urgent'] ? 0 : 1, $vendor['due']->format('Y-m-d'), -$vendor['left']])->values(),
            'ready' => $vendors->where('ready', '>', 0)->values(),
            'totals' => ['Owed to vendors' => $bills->sum('balance'), 'Waiting for the CEO' => $vendors->sum('left'), 'Released, not paid yet' => $vendors->sum('ready')],
            'history' => VendorRelease::query()->with(['creator', 'lines.bill'])->latest('id')->limit(10)->get(),
            'day' => AccountSetting::paymentDay(),
            'next' => AccountSetting::nextPaymentDate(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amounts' => ['required', 'array'], 'amounts.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'left' => ['required', 'array'], 'left.*' => ['required', 'numeric'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $release = $this->accounts->release($data['amounts'], $request->user(), $data['note'] ?? null, seen: $data['left']);
        $count = $release->lines->pluck('bill.payee_key')->unique()->count();

        return redirect()->route('accounts.releases.index')->with('success', rupees($release->amount).' is released for '.($count === 1 ? $release->lines[0]->bill->payee_name : "{$count} vendors").'. Accounts can pay it now.');
    }

    /** Money that is released but not paid yet can be taken back. */
    public function takeBack(Request $request): RedirectResponse
    {
        $ids = $request->validate(['bills' => ['required', 'array'], 'bills.*' => ['integer']])['bills'];
        $release = $this->accounts->takeBack($ids, $request->user());

        return back()->with('success', rupees(abs((float) $release->amount)).' is taken back. It is still owed.');
    }

    public function day(Request $request): RedirectResponse
    {
        $day = $request->validate(['day' => ['nullable', 'integer', 'between:0,6']])['day'] ?? null;
        AccountSetting::query()->firstOrNew(['name' => 'vendor_payment_day'])->fill(['value' => $day])->save();

        return back()->with('success', $day === null ? 'There is no fixed day for paying vendors.' : 'The usual day for paying vendors is '.self::DAYS[$day].'.');
    }
}
