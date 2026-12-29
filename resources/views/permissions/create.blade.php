@extends('layouts.app')

@section('content')

<h1 class="mb-6 text-2xl font-bold text-gray-900">
    Add Permission
</h1>

<div class="bg-white rounded shadow p-6">

    <form method="POST" action="{{ route('permissions.store') }}">

        @csrf

        <div class="mb-4">
            <label class="block mb-1 font-semibold">
                Permission Name
            </label>

            <input type="text"
                   name="name"
                   value="{{ old('name') }}"
                   placeholder="Example: dpr.approve"
                   class="w-full border rounded px-3 py-2"
                   required>

            @error('name')
                <div class="text-red-600 text-sm mt-1">
                    {{ $message }}
                </div>
            @enderror
        </div>

        <div class="mb-4">
            <label class="block mb-1 font-semibold">
                Module
            </label>

            <input type="text"
                   name="module"
                   value="{{ old('module') }}"
                   placeholder="Example: DPR"
                   class="w-full border rounded px-3 py-2">

            @error('module')
                <div class="text-red-600 text-sm mt-1">
                    {{ $message }}
                </div>
            @enderror
        </div>

        <div class="mb-4">
            <label class="block mb-1 font-semibold">
                Description
            </label>

            <textarea name="description"
                      rows="4"
                      class="w-full border rounded px-3 py-2"
                      placeholder="Explain what this permission allows">{{ old('description') }}</textarea>

            @error('description')
                <div class="text-red-600 text-sm mt-1">
                    {{ $message }}
                </div>
            @enderror
        </div>

        <div class="mb-4">
            <label class="inline-flex items-center">
                <input type="checkbox"
                       name="is_active"
                       value="1"
                       class="mr-2"
                       checked>

                Active
            </label>
        </div>

        <div class="flex gap-2">
            <button type="submit"
                    class="px-4 py-2 rounded bg-brand text-white hover:bg-brand-hover">
                Save
            </button>

            <a href="{{ route('permissions.index') }}"
               class="px-4 py-2 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                Back
            </a>
        </div>

    </form>

</div>

@endsection