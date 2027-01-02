@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    $new = ! $vendor->exists;
    $value = fn ($name) => old($name, $vendor->{$name});
    $star = fn ($name) => $new && in_array($name, ['mobile', 'address', 'city', 'state'], true) ? ' *' : '';
    $text = function (string $name, string $title, array $more = []) use ($value, $star, $field, $label, $new) {
        $attributes = collect(['type' => 'text', 'maxlength' => 255] + $more)->map(fn ($v, $k) => $k.'="'.e($v).'"')->implode(' ');
        return new \Illuminate\Support\HtmlString('<label class="'.$label.'">'.e($title).$star($name).'<input name="'.$name.'" value="'.e($value($name)).'" '.$attributes.($star($name) ? ' required' : '').' class="'.$field.'"></label>');
    };
@endphp
<div class="bright mx-auto max-w-5xl space-y-5">
    <div class="page-hero">
        <h1>{{ $new ? 'Add a vendor' : $vendor->vendor_name }}</h1>
        <p class="mt-1 text-sm text-blue-100">{{ $new ? 'Fields with * are needed.' : ($vendor->missing ? 'Still missing: '.implode(', ', $vendor->missing) : 'All details are filled in.') }}</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ $new ? route('vendors.store') : route('vendors.update', $vendor) }}" class="space-y-5"
          x-data="{ gst: @js((string) $value('gst_number')), pan: @js((string) $value('pan_number')), state: @js((string) $value('state')), none: @js((bool) $value('no_gst')), states: @js(\App\Rules\Gstin::STATES),
                    follow() { this.gst = this.gst.toUpperCase().replace(/\s/g, ''); if (this.gst.length === 15) { this.pan = this.gst.slice(2, 12); this.state = this.state || (this.states[this.gst.slice(0, 2)] ?? '') } } }">
        @csrf
        @unless($new) @method('PUT') @endunless

        <section class="panel">
            <h2 class="panel-title">Vendor</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="{{ $label }}">Name *<input type="text" name="vendor_name" required maxlength="255" value="{{ $value('vendor_name') }}" class="{{ $field }}"></label>
                <label class="{{ $label }}">Supplies<select name="material_category_id" class="{{ $field }}"><option value="">Choose the material</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected($value('material_category_id') == $category->id)>{{ $category->category_name }}</option>@endforeach</select></label>
                {{ $text('vendor_code', 'Vendor code') }}
                {{ $text('contact_person', 'Contact person') }}
                {{ $text('mobile', 'Mobile', ['inputmode' => 'tel']) }}
                {{ $text('alternate_mobile', 'Other mobile', ['inputmode' => 'tel']) }}
                {{ $text('email', 'Email', ['type' => 'email']) }}
                @unless($new)<label class="{{ $label }}">Status<select name="is_active" class="{{ $field }}"><option value="1" @selected($value('is_active'))>Active</option><option value="0" @selected(! $value('is_active'))>Inactive</option></select></label>@endunless
            </div>
        </section>

        <section class="panel">
            <h2 class="panel-title">GST and address</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="{{ $label }}">GST number{{ $new ? ' *' : '' }}<input type="text" name="gst_number" maxlength="20" x-model="gst" @input="follow()" :disabled="none" :required="@js($new) && ! none" class="{{ $field }} uppercase disabled:bg-gray-100"></label>
                    <label class="mt-2 flex items-center gap-2 text-sm text-gray-800"><input type="hidden" name="no_gst" value="0"><input type="checkbox" name="no_gst" value="1" x-model="none" class="h-5 w-5 rounded border-blue-300 text-accent"> This vendor has no GST number</label>
                </div>
                <label class="{{ $label }}">PAN<input type="text" name="pan_number" maxlength="10" x-model="pan" class="{{ $field }} uppercase"><span class="text-xs font-normal text-gray-600">Filled in from the GST number.</span></label>
                <label class="{{ $label }}">State{{ $star('state') }}<input type="text" name="state" maxlength="255" list="states" x-model="state" @required($new) class="{{ $field }}"></label>
                <label class="{{ $label }} sm:col-span-2 lg:col-span-1">Address{{ $star('address') }}<input type="text" name="address" maxlength="255" value="{{ $value('address') }}" @required($new) class="{{ $field }}"></label>
                {{ $text('city', 'City') }}
                {{ $text('pincode', 'PIN code', ['inputmode' => 'numeric', 'maxlength' => 6]) }}
            </div>
            <datalist id="states">@foreach(\App\Rules\Gstin::STATES as $name)<option value="{{ $name }}">@endforeach</datalist>
        </section>

        <section class="panel">
            <h2 class="panel-title">Payment<p>Copy the bank details from the vendor's bill or a cancelled cheque. Accounts sees them when paying.</p></h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {{ $text('account_holder', 'Account name') }}
                {{ $text('bank_name', 'Bank and branch') }}
                {{ $text('account_number', 'Account number', ['maxlength' => 30, 'autocomplete' => 'off']) }}
                {{ $text('ifsc_code', 'IFSC', ['maxlength' => 11]) }}
                {{ $text('upi_id', 'UPI ID', ['maxlength' => 100, 'placeholder' => 'name@bank']) }}
                {{ $text('credit_days', 'Credit days', ['type' => 'number', 'min' => 0, 'max' => 365]) }}
                {{ $text('payment_terms', 'Payment terms') }}
                <label class="{{ $label }} sm:col-span-2">Remarks<input type="text" name="remarks" maxlength="5000" value="{{ $value('remarks') }}" class="{{ $field }}"></label>
            </div>
        </section>

        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary max-sm:min-h-11">Save</button>
            @if(! $new && $vendor->missing)<button name="next" value="1" class="btn btn-success max-sm:min-h-11">Save and open the next one with something missing</button>@endif
            <a href="{{ route('vendors.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
