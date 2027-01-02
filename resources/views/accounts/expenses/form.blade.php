@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-base font-normal text-gray-900 sm:text-sm';
    $label = 'block text-sm font-semibold text-brand';
@endphp
<div class="bright mx-auto max-w-2xl space-y-5">
    <div class="page-hero">
        <h1>{{ $expense->exists ? 'Edit expense' : 'Add an expense' }}</h1>
        <p class="mt-1 text-sm text-blue-100">What you paid for the site with your own money.</p>
    </div>

    @include('accounts._messages')
    @if($expense->reason)<div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"><span class="font-semibold">Accountant:</span> {{ $expense->reason }}</div>@endif

    <form method="POST" enctype="multipart/form-data" class="panel space-y-4" action="{{ $expense->exists ? route('accounts.expenses.update', $expense) : route('accounts.expenses.store') }}">
        @csrf
        @if($expense->exists) @method('PUT') @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="{{ $label }}">Amount ₹
                <input type="number" name="amount" step="0.01" min="0.01" required inputmode="decimal" value="{{ old('amount', $expense->amount) }}" class="{{ $field }}">
            </label>
            <label class="{{ $label }}">Date
                <input type="date" name="bill_date" required max="{{ today()->format('Y-m-d') }}" value="{{ old('bill_date', $expense->bill_date->format('Y-m-d')) }}" class="{{ $field }}">
            </label>
            <label class="{{ $label }}">Project
                <select name="project_id" class="{{ $field }}" @required(! $officeAllowed)>
                    @if($officeAllowed)<option value="">Head Office, no project</option>@elseif($projects->count() !== 1)<option value="">Choose the project</option>@endif
                    @foreach($projects as $project)<option value="{{ $project->id }}" @selected(old('project_id', $expense->project_id) == $project->id)>{{ $project->project_name }}</option>@endforeach
                </select>
            </label>
            <label class="{{ $label }}">Type
                <select name="category" required class="{{ $field }}">
                    <option value="">Choose</option>
                    @foreach(config('accounts.categories') as $category)<option @selected(old('category', $expense->category) === $category)>{{ $category }}</option>@endforeach
                </select>
                <span class="text-xs font-normal text-gray-600">Choose Materials only for things bought for the work, such as nails or cement. Other expenses go to the CEO for approval.</span>
            </label>
            <label class="{{ $label }} sm:col-span-2">What was it for?
                <textarea name="description" rows="2" maxlength="1000" required class="{{ $field }}">{{ old('description', $expense->description) }}</textarea>
            </label>
        </div>
        @if($expense->exists && $expense->files->isNotEmpty())@include('accounts._files', ['files' => $expense->files])@endif
        @include('accounts._upload', ['required' => ! $expense->exists, 'label' => $expense->exists ? 'Add another photo' : 'Add a photo of the bill'])
        <div class="grid grid-cols-2 gap-2 sm:flex">
            <button class="btn btn-primary max-sm:min-h-11">Send to accountant</button>
            <a href="{{ route('accounts.expenses.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
