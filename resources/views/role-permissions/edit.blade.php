@extends('layouts.app')

@section('sticky', '1')

@section('content')

@php($editsOwnRole = auth()->user()->role_id === $role->id)

<form method="POST" action="{{ route('role-permissions.update', $role) }}"
      x-data="rolePermissions" @change="refresh()" @submit="submitting = true">
    @csrf
    @method('PUT')

    <div class="mb-4 flex items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $role->name }} permissions</h1>
            <p class="mt-1 text-sm text-gray-500">Tick what users with this role can open and do.</p>
        </div>
        <a href="{{ route('role-permissions.index') }}" class="btn btn-secondary">All roles</a>
    </div>

    <x-rds.alert />

    {{-- Stays in reach while the list scrolls --}}
    <div class="z-10 mb-4 rounded-xl border border-gray-200 bg-white p-3 shadow-sm lg:sticky lg:top-16">
        <div class="flex flex-wrap items-center gap-3">
            <label class="sr-only" for="permission-search">Find a permission</label>
            <input id="permission-search" type="search" x-model="search" @input="filter()" @keydown.enter.prevent
                   placeholder="Find a page or action"
                   class="w-full rounded-lg border-gray-300 text-sm sm:w-64">

            <div class="flex rounded-lg border border-gray-300 p-0.5 text-sm font-semibold" role="group" aria-label="Show">
                @foreach(['all' => 'All', 'on' => 'Allowed', 'off' => 'Not allowed'] as $value => $label)
                    <button type="button" @click="show = '{{ $value }}'; filter()"
                            :aria-pressed="show === '{{ $value }}'"
                            :class="show === '{{ $value }}' ? 'bg-brand text-white' : 'text-gray-600 hover:bg-gray-50'"
                            class="rounded-md px-3 py-1.5">{{ $label }}</button>
                @endforeach
            </div>

            <p class="text-sm text-gray-600" aria-live="polite">
                <span class="font-semibold text-gray-900" x-text="allowed"></span> of <span x-text="total"></span> allowed<span
                    x-show="changes" x-cloak class="font-semibold text-amber-700"> · <span x-text="changes"></span> unsaved</span>
            </p>

            <button type="submit" :disabled="!changes" class="btn btn-primary ml-auto w-full sm:w-auto">Save permissions</button>
        </div>
    </div>

    <div class="gap-5 xl:grid xl:grid-cols-[200px_minmax(0,1fr)]">

        <nav aria-label="Areas" class="hidden xl:block">
            <ul class="sticky top-36 space-y-0.5 text-sm">
                @foreach($areas as $area => $rows)
                    <li>
                        <a href="#area-{{ Str::slug($area) }}"
                           class="flex items-center justify-between gap-2 rounded-lg px-3 py-1.5 text-gray-700 hover:bg-gray-100">
                            <span>{{ $area }}</span>
                            <span class="text-xs text-gray-500" x-text="counts['{{ Str::slug($area) }}']"></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="space-y-5">
            @foreach($areas as $area => $rows)
                <section id="area-{{ Str::slug($area) }}" data-area="{{ Str::slug($area) }}"
                         class="scroll-mt-36 rounded-xl border border-gray-200 bg-white shadow-sm">

                    <header class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-t-xl border-b border-gray-200 bg-gray-50 px-4 py-2.5">
                        <h2 class="font-bold text-gray-900">{{ $area }}</h2>
                        <span class="text-xs text-gray-500" x-text="counts['{{ Str::slug($area) }}']"></span>
                        @if($area === \App\Support\PermissionCatalogue::UNUSED)
                            <span class="text-xs text-gray-500">No page checks these yet, so ticking them changes nothing.</span>
                        @endif
                        <div class="ml-auto flex gap-3 text-sm font-semibold text-accent">
                            <button type="button" class="hover:underline" @click="setArea($el, 'all')" aria-label="Allow all in {{ $area }}">Allow all</button>
                            <button type="button" class="hover:underline" @click="setArea($el, 'view')" aria-label="View only in {{ $area }}">View only</button>
                            <button type="button" class="hover:underline" @click="setArea($el, 'none')" aria-label="Clear all in {{ $area }}">Clear</button>
                        </div>
                    </header>

                    <div class="divide-y divide-gray-100">
                        @foreach($rows as $title => $actions)
                            <fieldset data-row class="px-4 py-2.5 md:flex md:items-start md:gap-4">
                                <legend class="sr-only">{{ $title }}</legend>
                                <div aria-hidden="true" class="mb-2 text-sm font-semibold text-gray-800 md:mb-0 md:w-52 md:shrink-0 md:pt-1.5">{{ $title }}</div>

                                <div class="flex flex-wrap gap-2">
                                    @foreach($actions as $action)
                                        <label data-item data-text="{{ Str::lower($area.' '.$title.' '.$action['label'].' '.$action['name']) }}"
                                               title="{{ $action['hint'] }}"
                                               class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm text-gray-600 hover:bg-gray-50 has-[:checked]:border-brand has-[:checked]:bg-brand-soft has-[:checked]:font-semibold has-[:checked]:text-brand">
                                            <input type="checkbox" name="permissions[]" value="{{ $action['id'] }}" data-name="{{ $action['name'] }}"
                                                   class="h-4 w-4 rounded border-gray-300 text-brand focus:ring-accent"
                                                   @checked(in_array($action['id'], $assignedPermissions))>
                                            {{ $action['label'] }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                </section>
            @endforeach

            <p x-show="empty" x-cloak class="rounded-xl border border-dashed border-gray-300 px-4 py-10 text-center text-gray-500">
                Nothing matches. Try another word or choose All.
            </p>

            <button type="submit" :disabled="!changes" class="btn btn-primary w-full lg:hidden">Save permissions</button>
        </div>
    </div>
</form>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('rolePermissions', () => ({
        search: '', show: 'all', allowed: 0, total: 0, changes: 0, counts: {}, empty: false, submitting: false,

        init() {
            // Browsers can restore old ticks on reload; start from what is saved.
            this.boxes().forEach(box => { box.checked = box.defaultChecked; });
            this.refresh();
            window.addEventListener('beforeunload', event => {
                if (this.changes && !this.submitting) event.preventDefault();
            });
            this.$root.addEventListener('submit', event => {
                const lost = @json($editsOwnRole) && this.boxes().some(box =>
                    box.dataset.name.startsWith('role_permissions.') && box.defaultChecked && !box.checked);
                if (lost && !confirm('This is your own role. You will lose access to Role Permissions. Save anyway?')) {
                    event.preventDefault();
                    this.submitting = false;
                }
            });
        },

        boxes(root = this.$root) {
            return [...root.querySelectorAll('input[name="permissions[]"]')];
        },

        refresh() {
            const boxes = this.boxes();
            this.total = boxes.length;
            this.allowed = boxes.filter(box => box.checked).length;
            this.changes = boxes.filter(box => box.checked !== box.defaultChecked).length;
            this.$root.querySelectorAll('[data-area]').forEach(area => {
                const inArea = this.boxes(area);
                this.counts[area.dataset.area] = `${inArea.filter(box => box.checked).length}/${inArea.length}`;
            });
        },

        // Only what is visible changes, so a search can be combined with "Allow all".
        setArea(button, mode) {
            this.boxes(button.closest('[data-area]')).forEach(box => {
                if (box.closest('[data-item]').hidden) return;
                box.checked = mode === 'all' || (mode === 'view' && box.dataset.name.endsWith('.view'));
            });
            this.refresh();
        },

        filter() {
            const words = this.search.toLowerCase().split(/\s+/).filter(Boolean);
            let found = 0;
            this.$root.querySelectorAll('[data-item]').forEach(item => {
                const on = item.querySelector('input').checked;
                item.hidden = !words.every(word => item.dataset.text.includes(word))
                    || (this.show === 'on' && !on) || (this.show === 'off' && on);
                if (!item.hidden) found++;
            });
            this.$root.querySelectorAll('[data-row], [data-area]').forEach(group => {
                group.hidden = !group.querySelector('[data-item]:not([hidden])');
            });
            this.empty = found === 0;
        },
    }));
});
</script>
@endsection
