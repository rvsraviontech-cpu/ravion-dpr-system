@extends('layouts.app')

@section('content')
@php $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900'; @endphp
<div class="bright mx-auto max-w-4xl space-y-5">
    <div class="page-hero">
        <h1>Paying Accounts</h1>
        <p class="mt-1 text-sm text-blue-100">The accounts bills are paid from and clients pay into. Write only the bank's name and the last 4 digits, never a PIN or password.</p>
    </div>

    @include('accounts._messages')

    @foreach([...$accounts, new \App\Models\MoneyAccount(['kind' => 'Company bank account'])] as $account)
        <section class="panel">
            @unless($account->exists)<h2 class="panel-title">Add an account</h2>@endunless
            <form method="POST" action="{{ $account->exists ? route('accounts.money-accounts.update', $account) : route('accounts.money-accounts.store') }}"
                  class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1.3fr_1.2fr_1.5fr_auto_auto]">
                @csrf
                @if($account->exists) @method('PUT') @endif
                <label class="text-sm font-semibold text-brand">Name<input type="text" name="name" required maxlength="100" value="{{ $account->name }}" class="{{ $field }}"></label>
                <label class="text-sm font-semibold text-brand">Type<select name="kind" class="{{ $field }}">@foreach(\App\Models\MoneyAccount::KINDS as $kind)<option @selected($account->kind === $kind)>{{ $kind }}</option>@endforeach</select></label>
                <label class="text-sm font-semibold text-brand">Bank and last 4 digits<input type="text" name="details" maxlength="255" value="{{ $account->details }}" class="{{ $field }}"></label>
                @if($account->exists)<label class="flex items-center gap-2 pb-2 text-sm text-gray-800"><input type="checkbox" name="is_active" value="1" @checked($account->is_active) class="rounded border-blue-300 text-accent"> In use</label>@endif
                <button class="btn {{ $account->exists ? 'btn-secondary' : 'btn-primary' }}">{{ $account->exists ? 'Save' : 'Add' }}</button>
            </form>
        </section>
    @endforeach
</div>
@endsection
