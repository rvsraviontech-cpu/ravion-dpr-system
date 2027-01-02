<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountSetting;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The amount up to which materials and site expenses are paid without the CEO. */
class ApprovalLimitController extends Controller
{
    public function edit(): View
    {
        $setting = AccountSetting::query()->where('name', AccountSetting::APPROVAL_LIMIT)->first();

        return view('accounts.approval-limit', [
            'limit' => AccountSetting::approvalLimit(),
            'changes' => $setting ? AuditLog::query()->with('user')->where('record_type', 'AccountSetting')->where('record_id', $setting->id)->latest('id')->limit(20)->get() : collect(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $limit = $request->validate(['limit' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000']], ['limit.required' => 'Write the amount.'])['limit'];
        AccountSetting::query()->firstOrNew(['name' => AccountSetting::APPROVAL_LIMIT])->fill(['value' => (string) (float) $limit])->save();

        return back()->with('success', 'The limit is '.rupees($limit).'. It counts for bills entered or changed from now on.');
    }
}
