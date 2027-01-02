<label x-data="{ files: [] }" class="flex cursor-pointer items-center gap-3 rounded-lg border-2 border-dashed border-blue-300 bg-brand-soft/50 px-4 py-3 text-sm hover:border-accent hover:bg-brand-soft focus-within:border-accent">
    <svg class="h-7 w-7 shrink-0 text-accent" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 16v2.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5V16"/></svg>
    <span class="min-w-0">
        <span class="block font-semibold text-brand">{{ $label }}</span>
        <span class="block break-words text-xs text-gray-600" x-text="files.length ? files.join(', ') : 'Tap to choose. Photo or PDF, up to 10 MB each'"></span>
    </span>
    <input type="file" name="{{ $name ?? 'files' }}[]" multiple @required($required ?? false) accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only"
           @change="files = Array.from($event.target.files, file => file.name); {{ ($send ?? false) ? 'files.length && $el.form.requestSubmit()' : '' }}">
</label>
