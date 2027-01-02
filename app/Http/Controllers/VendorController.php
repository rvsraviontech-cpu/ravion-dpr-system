<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\MaterialCategory;
use App\Models\Vendor;
use App\Rules\Gstin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VendorController extends Controller
{
    public function index(Request $request): View
    {
        $vendors = Vendor::query()->with('category')
            ->when($request->input('material_category_id'), fn ($query, $id) => $query->where('material_category_id', $id))
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status')))
            ->when($request->boolean('missing'), fn ($query) => $query->incomplete())
            ->when(trim((string) $request->input('search')), fn ($query, $search) => $query->where(function ($any) use ($search): void {
                foreach (['vendor_name', 'vendor_code', 'contact_person', 'mobile', 'gst_number'] as $field) {
                    $any->orWhere($field, 'like', "%{$search}%");
                }
            }))
            ->orderBy('vendor_name')->paginate(20)->withQueryString();

        return view('vendors.index', [
            'vendors' => $vendors,
            'categories' => $this->categories(),
            'counts' => ['All' => Vendor::query()->count(), 'Active' => Vendor::query()->where('is_active', true)->count()],
            'incomplete' => Vendor::query()->where('is_active', true)->incomplete()->count(),
        ]);
    }

    public function create(): View
    {
        return view('vendors.form', ['vendor' => new Vendor(['is_active' => true]), 'categories' => $this->categories()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $vendor = Vendor::create($this->validated($request, new Vendor) + ['is_active' => true]);
        AuditHelper::log('Vendors', 'Created', 'Vendor', $vendor->id, 'Vendor created: '.$vendor->vendor_name, null, $vendor->toArray());

        return redirect()->route('vendors.index')->with('success', "{$vendor->vendor_name} is added.".$this->stillMissing($vendor));
    }

    public function edit(Vendor $vendor): View
    {
        return view('vendors.form', ['vendor' => $vendor, 'categories' => $this->categories()]);
    }

    public function update(Request $request, Vendor $vendor): RedirectResponse
    {
        $old = $vendor->toArray();
        $vendor->update($this->validated($request, $vendor));
        AuditHelper::log('Vendors', 'Updated', 'Vendor', $vendor->id, 'Vendor updated: '.$vendor->vendor_name, $old, $vendor->fresh()->toArray());

        // While filling in missing details, the next vendor opens by itself.
        if ($request->boolean('next') && $next = Vendor::query()->where('is_active', true)->incomplete()->where('vendor_name', '>', $vendor->vendor_name)->orderBy('vendor_name')->first()) {
            return redirect()->route('vendors.edit', $next)->with('success', "{$vendor->vendor_name} is saved. This is the next one with something missing.");
        }

        return redirect()->route('vendors.index', $request->boolean('next') ? ['missing' => 1] : [])->with('success', "{$vendor->vendor_name} is saved.".$this->stillMissing($vendor));
    }

    public function toggleStatus(Vendor $vendor): RedirectResponse
    {
        $old = $vendor->toArray();
        $vendor->update(['is_active' => ! $vendor->is_active]);
        $word = $vendor->is_active ? 'activated' : 'deactivated';
        AuditHelper::log('Vendors', ucfirst($word), 'Vendor', $vendor->id, "Vendor {$word}: {$vendor->vendor_name}", $old, $vendor->fresh()->toArray());

        return back()->with('success', "{$vendor->vendor_name} is {$word}.");
    }

    private function categories(): Collection
    {
        return MaterialCategory::query()->where('is_active', true)->orderBy('category_name')->get();
    }

    private function stillMissing(Vendor $vendor): string
    {
        return $vendor->missing ? ' Still missing: '.implode(', ', $vendor->missing).'.' : '';
    }

    private function validated(Request $request, Vendor $vendor): array
    {
        foreach (['gst_number', 'pan_number', 'ifsc_code'] as $field) {
            $request->merge([$field => filled($request->input($field)) ? strtoupper(preg_replace('/\s+/', '', $request->input($field))) : null]);
        }
        if ($request->boolean('no_gst')) {
            $request->merge(['gst_number' => null]);
        }

        // A new vendor comes with its details. On an old one they are filled in step by step, and what was
        // saved before is checked only when it is changed.
        $new = $vendor->exists ? 'nullable' : 'required';
        $changed = fn (string $field, mixed ...$rules): array => $request->input($field) === $vendor->{$field} ? [] : $rules;
        $data = $request->validate([
            'vendor_name' => ['required', 'string', 'max:255'],
            'vendor_code' => ['nullable', 'string', 'max:255', Rule::unique('vendors')->ignore($vendor->id)],
            'material_category_id' => ['nullable', 'exists:material_categories,id'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'mobile' => [$new, 'string', 'max:255'],
            'alternate_mobile' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => [$new, 'string', 'max:255'],
            'city' => [$new, 'string', 'max:255'],
            'state' => [$new, 'string', 'max:255'],
            'pincode' => ['nullable', 'string', 'max:255', ...$changed('pincode', 'digits:6')],
            'no_gst' => ['boolean'],
            'gst_number' => [Rule::requiredIf(! $vendor->exists && ! $request->boolean('no_gst')), 'nullable', 'string', ...$changed('gst_number', new Gstin, Rule::unique('vendors')->ignore($vendor->id))],
            'pan_number' => ['nullable', 'string', ...$changed('pan_number', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/')],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'account_holder' => ['nullable', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'regex:/^[0-9A-Za-z]{6,30}$/'],
            'ifsc_code' => ['nullable', 'required_with:account_number', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'upi_id' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\-]{2,}@[A-Za-z][\w.\-]+$/'],
            'remarks' => ['nullable', 'string', 'max:5000'],
        ] + ($vendor->exists ? ['is_active' => ['required', 'boolean']] : []), [
            'gst_number.required' => 'Enter the GST number, or tick that the vendor has none.',
            'gst_number.unique' => 'Another vendor already has this GST number.',
            'pan_number.regex' => 'A PAN has 10 characters, such as ABCDE1234F.',
            'ifsc_code.regex' => 'An IFSC has 11 characters, such as HDFC0001234.',
            'ifsc_code.required_with' => 'Enter the IFSC of the bank account.',
            'account_number.regex' => 'The account number has only digits and letters, without spaces.',
            'upi_id.regex' => 'A UPI ID looks like name@bank.',
            'pincode.digits' => 'A PIN code has 6 digits.',
        ]);

        $data['credit_days'] = (int) ($data['credit_days'] ?? 0);
        $data['no_gst'] = $request->boolean('no_gst');
        // The PAN is part of the GST number.
        if (blank($data['pan_number'] ?? null) && strlen((string) ($data['gst_number'] ?? '')) === 15) {
            $data['pan_number'] = substr($data['gst_number'], 2, 10);
        }

        return $data;
    }
}
