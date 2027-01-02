<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\ContractType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContractTypeController extends Controller
{
    public function index(): View
    {
        return view('accounts.contracts.types', ['types' => ContractType::query()->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        ContractType::create($this->validated($request, new ContractType));

        return back()->with('success', 'Contract type added.');
    }

    public function update(Request $request, ContractType $type): RedirectResponse
    {
        $type->update($this->validated($request, $type) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Contract type saved.');
    }

    private function validated(Request $request, ContractType $type): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('contract_types')->ignore($type->id)]], ['name.unique' => 'This type is already in the list.']);
    }
}
