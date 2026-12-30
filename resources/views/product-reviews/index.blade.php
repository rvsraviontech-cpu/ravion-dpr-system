@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-6xl">
    <div class="mb-4">
        <h1 class="text-2xl font-bold text-gray-900">Product Approvals</h1>
        <p class="mt-1 text-sm text-gray-500">Products, sizes, grades and brands added by engineers. They are already usable; check the name and category, then approve.</p>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif

    <nav class="mb-3 flex gap-2" aria-label="Show">
        <a href="{{ route('product-reviews.index') }}" class="btn {{ $showDone ? 'btn-secondary' : 'btn-primary' }}">Waiting ({{ $pendingCount }})</a>
        <a href="{{ route('product-reviews.index', ['show' => 'done']) }}" class="btn {{ $showDone ? 'btn-primary' : 'btn-secondary' }}">Done</a>
    </nav>

    <div class="overflow-x-auto">
        <table class="sheet">
            <thead>
                <tr>
                    <th scope="col">Added</th>
                    <th scope="col" class="hidden sm:table-cell">Type</th>
                    <th scope="col" class="hidden sm:table-cell">Project</th>
                    <th scope="col">By</th>
                    <th scope="col" class="hidden sm:table-cell">On</th>
                    <th scope="col">{{ $showDone ? 'Result' : 'Action' }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($reviews as $review)
                    <tr>
                        <td>
                            <a href="{{ route('product-reviews.show', $review) }}" class="font-semibold text-accent hover:underline">{{ $review->entry_name }}</a>
                            @if($review->entry_type !== 'product')
                                <div class="text-xs text-gray-500">for {{ $review->product?->material_type_name }}</div>
                            @endif
                            <div class="text-xs text-gray-500 sm:hidden">{{ $review->type_label }}{{ $review->project ? ' · '.$review->project->project_name : '' }}</div>
                        </td>
                        <td class="hidden sm:table-cell">{{ $review->type_label }}</td>
                        <td class="hidden sm:table-cell">{{ $review->project?->project_name ?? '-' }}</td>
                        <td>{{ $review->requester?->name ?? '-' }}</td>
                        <td class="hidden whitespace-nowrap sm:table-cell">{{ $review->created_at->format('d M Y, h:i A') }}</td>
                        <td>
                            @if($showDone)
                                {{ $review->outcome }}
                                <div class="text-xs text-gray-500">{{ $review->reviewer?->name }}, {{ $review->reviewed_at?->format('d M Y') }}</div>
                            @else
                                <a href="{{ route('product-reviews.show', $review) }}" class="font-semibold text-accent hover:underline">Check</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="sheet-mid text-gray-500">{{ $showDone ? 'Nothing reviewed yet.' : 'Nothing is waiting for approval.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $reviews->links() }}</div>
</div>
@endsection
