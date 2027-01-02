@extends('layouts.app')

@section('content')
@php $field = 'w-full rounded-lg border-blue-300 text-sm text-gray-900'; @endphp
<div class="bright mx-auto max-w-3xl space-y-5">
    <div class="page-hero flex items-center justify-between gap-4">
        <div><h1>Contract Types</h1><p class="mt-1 text-sm text-blue-100">What a contract can be awarded for.</p></div>
        <a href="{{ route('accounts.contracts.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
    </div>

    @include('accounts._messages')

    <section class="panel">
        <form method="POST" action="{{ route('accounts.contracts.types.store') }}" class="flex gap-2">
            @csrf
            <input type="text" name="name" required maxlength="100" placeholder="New type, such as Lift work" aria-label="New contract type" value="{{ old('name') }}" class="{{ $field }} min-w-0 flex-1">
            <button class="btn btn-primary">Add</button>
        </form>
        <ul class="mt-4 divide-y divide-blue-100">
            @foreach($types as $type)
                <li class="py-2">
                    <form method="POST" action="{{ route('accounts.contracts.types.update', $type) }}" class="flex flex-wrap items-center gap-3">
                        @csrf @method('PUT')
                        <input type="text" name="name" required maxlength="100" value="{{ $type->name }}" aria-label="Contract type" class="{{ $field }} min-w-0 flex-1 max-sm:basis-full">
                        <label class="flex items-center gap-2 text-sm text-gray-800"><input type="checkbox" name="is_active" value="1" @checked($type->is_active) class="h-5 w-5 rounded border-blue-300 text-accent"> In use</label>
                        <button class="btn btn-secondary">Save</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </section>
</div>
@endsection
