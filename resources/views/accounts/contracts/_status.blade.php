@php [$text, $tone] = ['Draft' => ['Draft', 'bg-yellow-100 text-yellow-800'], 'Open' => ['Awarded', 'bg-green-100 text-green-800'], 'Closed' => ['Closed', 'bg-gray-200 text-gray-700']][$job->status]; @endphp
<span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $tone }}">{{ $text }}</span>
