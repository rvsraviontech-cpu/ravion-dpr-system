@extends('layouts.app')

@section('content')

<h1 class="mb-6 text-2xl font-bold text-gray-900">
    Add Material Category
</h1>

@if($errors->any())
    <div class="bg-red-100 text-red-800 p-4 rounded mb-4">
        @foreach($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<form method="POST"
      action="{{ route('material-categories.store') }}"
      class="bg-white p-6 rounded shadow">

    @csrf

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        <div>
            <label class="block font-semibold mb-1">Category Name</label>
            <input type="text"
                   name="category_name"
                   class="border p-2 rounded w-full"
                   required>
        </div>

        <div>
            <label class="block font-semibold mb-1">Category Code</label>
            <input type="text"
                   name="category_code"
                   class="border p-2 rounded w-full">
        </div>

        <div class="md:col-span-2">
            <label class="block font-semibold mb-1">Remarks</label>
            <textarea name="remarks"
                      class="border p-2 rounded w-full"></textarea>
        </div>

    </div>

    <div class="mt-6 flex gap-3">
        <button type="submit"
                class="px-4 py-2 rounded bg-brand text-white hover:bg-brand-hover">
            Save Category
        </button>

        <a href="{{ route('material-categories.index') }}"
           class="px-4 py-2 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
            Back
        </a>
    </div>

</form>

@endsection