@props(['title', 'empty' => 'Nothing added yet. Search for a material above.'])

<section class="mb-4 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-labelledby="entry-list-title">
    <div class="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3 sm:px-5">
        <h2 id="entry-list-title" class="text-lg font-bold text-gray-900">{{ $title }}</h2>
        <span id="item-count" class="shrink-0 whitespace-nowrap rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">0</span>
    </div>
    <div id="entry-items" class="divide-y divide-gray-100"></div>
    <p id="no-items" class="px-5 py-8 text-center text-sm text-gray-500">{{ $empty }}</p>
    <div id="item-inputs"></div>
</section>
