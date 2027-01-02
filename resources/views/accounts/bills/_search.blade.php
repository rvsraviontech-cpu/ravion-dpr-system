<nav class="-mx-1 mb-4 flex gap-1 overflow-x-auto pb-1" aria-label="Bills">
    @foreach($tabs as $key => $label)
        <a href="{{ route($page, ['tab' => $key] + request()->except('tab', 'page')) }}" @if($tab === $key) aria-current="page" @endif
           class="whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-brand text-white' : 'text-brand hover:bg-brand-soft' }}">
            {{ $label }}@if($key === 'check' && $toCheck) <span class="ml-1 rounded-full bg-gold px-1.5 text-xs text-brand">{{ $toCheck }}</span>@endif
        </a>
    @endforeach
</nav>

<form method="GET" class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.3fr)_auto]">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <input type="search" name="search" value="{{ request('search') }}" placeholder="Name, bill number or what it was for" aria-label="Search" class="rounded-lg border-blue-300 text-sm">
    <select name="kind" aria-label="Type" class="rounded-lg border-blue-300 text-sm">
        <option value="">All types</option>
        @foreach(\App\Models\AccountBill::KINDS as $kind)<option @selected(request('kind') === $kind)>{{ $kind }}</option>@endforeach
    </select>
    <select name="project_id" aria-label="Project" class="rounded-lg border-blue-300 text-sm">
        <option value="">All projects</option>
        <option value="none" @selected(request('project_id') === 'none')>Head Office</option>
        @foreach($projects as $project)<option value="{{ $project->id }}" @selected(request('project_id') == $project->id)>{{ $project->project_name }}</option>@endforeach
    </select>
    <button class="btn btn-secondary">Search</button>
</form>
