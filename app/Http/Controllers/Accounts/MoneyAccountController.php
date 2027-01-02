<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\MoneyAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MoneyAccountController extends Controller
{
    public function index(): View
    {
        return view('accounts.money-accounts', ['accounts' => MoneyAccount::query()->orderBy('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        MoneyAccount::create($this->validated($request, new MoneyAccount) + ['is_active' => true]);

        return back()->with('success', 'Account added.');
    }

    public function update(Request $request, MoneyAccount $moneyAccount): RedirectResponse
    {
        $moneyAccount->update($this->validated($request, $moneyAccount) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Account saved.');
    }

    private function validated(Request $request, MoneyAccount $account): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('money_accounts')->ignore($account->id)],
            'kind' => ['required', Rule::in(MoneyAccount::KINDS)],
            'details' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
