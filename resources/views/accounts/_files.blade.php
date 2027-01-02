{{-- Photos and PDFs kept in Accounts. $files: AccountFile; $photos: receipt photos, if any. --}}
<div class="flex flex-wrap gap-3">
    @foreach($photos ?? [] as $photo)
        <a href="{{ $photo->file_url }}" target="_blank" rel="noopener noreferrer" class="block w-28" title="{{ $photo->original_name }}">
            @if($photo->mime_type === 'application/pdf')
                <span class="flex h-28 items-center justify-center rounded-lg border border-blue-200 bg-brand-soft text-sm font-bold text-brand">PDF</span>
            @else
                <img src="{{ $photo->file_url }}" alt="Bill" loading="lazy" class="h-28 w-28 rounded-lg border border-blue-200 object-cover">
            @endif
        </a>
    @endforeach
    @foreach($files as $file)
        <a href="{{ route('accounts.files.show', $file) }}" target="_blank" rel="noopener noreferrer" class="block w-28" title="{{ $file->original_name }}">
            @if($file->isPdf())
                <span class="flex h-28 items-center justify-center rounded-lg border border-blue-200 bg-brand-soft text-sm font-bold text-brand">PDF</span>
            @else
                <img src="{{ route('accounts.files.show', $file) }}" alt="{{ $file->original_name }}" loading="lazy" class="h-28 w-28 rounded-lg border border-blue-200 object-cover">
            @endif
        </a>
    @endforeach
</div>
