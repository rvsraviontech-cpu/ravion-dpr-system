@extends('layouts.app')

@section('content')
<style>
/* Work Done resource entries: explicit CSS because dynamic JS classes are not scanned by Vite/Tailwind. */
.rwd-entry-row{display:grid;grid-template-columns:minmax(0,1fr);align-items:end;gap:8px}
.rwd-entry-row>label{min-width:0;display:block}
.rwd-entry-row>label>input,.rwd-entry-row>label>select{display:block;width:100%;min-width:0;margin-top:4px}
.rwd-entry-row>button{min-height:38px;white-space:nowrap}
.rwd-machine-filters{display:grid;grid-template-columns:minmax(0,1fr);gap:8px}
.rwd-machine-filters>label{min-width:0}
.rwd-machine-filters>label>input,.rwd-machine-filters>label>select{display:block;width:100%;min-width:0;margin-top:4px}
@media(min-width:768px){
.rwd-entry-three{grid-template-columns:minmax(0,1fr) 155px 145px}
.rwd-entry-machinery{grid-template-columns:minmax(0,1fr) 100px 135px 155px}
.rwd-machine-filters{grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) minmax(0,1fr) minmax(0,1.2fr)}
}
</style>


@php
    $inputClass = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base text-gray-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-400 sm:py-2 sm:text-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';

    $summaryItems = [
        ['key' => 'activities', 'label' => 'Activities', 'value' => $works->count()],
        ['key' => 'labour', 'label' => 'Labour', 'value' => 0],
        ['key' => 'materials', 'label' => 'Materials', 'value' => 0],
        ['key' => 'photos', 'label' => 'Photos', 'value' => 0],
    ];
@endphp

<div class="mx-auto max-w-full">

    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 sm:text-3xl">
                Daily Work Execution
            </h1>

            <p class="mt-1 text-gray-500">
                {{ $workDone ? 'Correct the saved activities. Activities already in a DPR are not shown.' : 'Record the activities of the day for one Project and Date. They are added to the DPR later.' }}
            </p>
        </div>

        <a href="{{ $workDone ? route('work-done.show', $workDone) : route('work-done.index') }}"
           class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
            Back
        </a>
    </div>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-5 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-700">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-5 rounded-lg border border-red-300 bg-red-50 p-4 text-red-700">
            <p class="mb-2 font-semibold">
                Please correct the following:
            </p>

            <ul class="ml-5 list-disc">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ $workDone ? route('work-done.update', $workDone) : route('work-done.store') }}"
          enctype="multipart/form-data"
          data-ref-work-done-form
          data-ref-materials-url="{{ route('work-done.available-materials') }}"
          data-labour-url="{{ route('work-done.available-labour', array_filter(['header_id' => $workDone?->id])) }}"
          data-bible-operations-url="{{ route('work-done-bible.approved-operations') }}">

        @csrf
        @if($workDone) @method('PUT') @endif

        <x-rds.summary-bar
            :title="$workDone ? 'Edit Daily Execution' : 'Today\'s Execution'"
            subtitle="Updates as you fill in the form."
            :items="$summaryItems"
        />

        <div class="mt-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">

            <x-rds.section-title
                title="Project & Date"
                subtitle="The Engineer is captured automatically from the logged-in user."
                icon="🏗️"
            />

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-4">

                <div class="xl:col-span-2">
                    <label class="{{ $labelClass }}">
                        Project <span class="text-red-500">*</span>
                    </label>

                    <select name="project_id"
                            class="{{ $inputClass }}"
                            data-ref-project-field
                            required>

                        <option value="">Select Project</option>

                        @foreach($projects as $project)
                            <option value="{{ $project->id }}"
                                {{ (string) old('project_id', $workDone?->project_id) === (string) $project->id ? 'selected' : '' }}>
                                {{ $project->project_name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="{{ $labelClass }}">
                        Work Date <span class="text-red-500">*</span>
                    </label>

                    <input type="date"
                           name="work_date"
                           value="{{ old('work_date', ($workDone?->work_date ?? now())->format('Y-m-d')) }}"
                           class="{{ $inputClass }}"
                           data-ref-work-date-field
                           @readonly($workDone)
                           required>
                </div>

                <div class="hidden sm:block">
                    <label class="{{ $labelClass }}">
                        Engineer
                    </label>

                    <input type="text"
                           value="{{ $workDone?->engineer?->name ?? auth()->user()->name }}"
                           class="{{ $inputClass }} bg-gray-100"
                           readonly>
                </div>

                <div class="md:col-span-2 xl:col-span-4">
                    <label class="{{ $labelClass }}">
                        Daily Remarks
                    </label>

                    <textarea name="remarks"
                              rows="2"
                              maxlength="3000"
                              class="{{ $inputClass }}"
                              placeholder="Optional overall remarks for today's work execution">{{ old('remarks', $workDone?->remarks) }}</textarea>
                </div>

            </div>

            <div class="mt-3 rounded-lg bg-blue-50 px-3 py-2 text-xs text-blue-800 sm:hidden">
                Engineer: <span class="font-semibold">{{ $workDone?->engineer?->name ?? auth()->user()->name }}</span>
            </div>
        </div>

        <div class="mt-6">

            <x-rds.repeater
                title="Work Activities"
                subtitle="Each activity has its own location, quantity, labour, equipment, materials and photos."
                add-label="+ Add Another Work Activity"
                container-id="work-activity-container"
                template-id="work-activity-template"
            >

                @foreach($works as $index => $work)
                    <x-rds.activity-card :index="$index" :status="$work['execution_status'] ?? 'In Progress'">
                        @if(! empty($work['id']))
                            <input type="hidden" name="works[{{ $index }}][id]" value="{{ $work['id'] }}">
                        @endif
                        <div class="space-y-4 p-3 sm:space-y-5 sm:p-5">@include('work-done._activity')</div>
                    </x-rds.activity-card>
                @endforeach

                <x-slot:template>
                    <x-rds.activity-card index="__INDEX__" status="In Progress">
                        <div class="space-y-4 p-3 sm:space-y-5 sm:p-5">@include('work-done._activity', ['index' => '__INDEX__', 'work' => []])</div>
                    </x-rds.activity-card>
                </x-slot:template>

            </x-rds.repeater>

        </div>

        <div data-labour-overview hidden class="mt-6 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            <p data-text role="status" class="font-semibold"></p>
            <details data-free class="[&[hidden]]:hidden">
                <summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-accent">Show who is not on any work</summary>
                <div data-free-names class="space-y-1"></div>
            </details>
        </div>
        <div data-form-problems hidden role="alert" tabindex="-1" class="mt-6 scroll-mt-24 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-700">
            <p class="font-semibold">Not saved yet. Everything you entered is still here.</p>
            <ul class="ml-5 mt-1 list-disc"></ul>
        </div>

        <div class="ravion-save-bar sticky bottom-[68px] z-30 mt-6 flex flex-col gap-3 border-t border-gray-200 bg-white/95 py-3 backdrop-blur sm:flex-row lg:static lg:border-0 lg:bg-transparent lg:py-0">

            <button type="submit"
                    class="w-full rounded-lg px-7 py-3 font-semibold sm:w-auto bg-brand text-white hover:bg-brand-hover">
                {{ $workDone ? 'Save Changes' : 'Save Daily Work Execution' }}
            </button>

            <a href="{{ $workDone ? route('work-done.show', $workDone) : route('work-done.index') }}"
               class="w-full rounded-lg px-7 py-3 text-center font-semibold sm:w-auto border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                Cancel
            </a>

        </div>

        {{-- Behaviour of the labour lists and of saving is in resources/js/work-done-form.js --}}
        <template data-labour-row>
            <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-gray-200 bg-white px-3 py-2 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50 [&[hidden]]:hidden">
                <input type="checkbox" class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-400 text-emerald-700">
                <span class="min-w-0">
                    <span data-name class="block break-words text-sm font-semibold text-gray-900"></span>
                    <span data-details class="block break-words text-xs text-gray-600"></span>
                    <span data-also class="block break-words text-xs font-semibold text-amber-800"></span>
                </span>
            </label>
        </template>
        <template data-labour-group>
            <div class="[&[hidden]]:hidden">
                <div class="flex items-center justify-between gap-2 rounded-lg bg-slate-100 pl-3 pr-1">
                    <button type="button" data-open class="flex min-h-11 min-w-0 flex-1 items-center gap-2 text-left text-sm font-bold text-gray-800">
                        <span data-arrow aria-hidden="true" class="transition-transform">▸</span>
                        <span data-title class="min-w-0 break-words"></span>
                        <span data-ticked class="shrink-0 text-emerald-800"></span>
                    </button>
                    <button type="button" data-all class="[&[hidden]]:hidden min-h-11 shrink-0 px-2 text-sm font-semibold text-accent hover:underline"></button>
                </div>
                <div data-rows class="[&[hidden]]:hidden mt-2 grid gap-2 sm:grid-cols-2 xl:grid-cols-3"></div>
            </div>
        </template>
    </form>
</div>

<script src="{{ asset('js/ravion-execution.js') }}?v=20261230-labour-by-name"></script>



<script>
// Create-screen collapse guard: runs independently of cached external scripts.
// The existing repeater still owns activity creation, indexing and materials.
(() => {
  const form = document.querySelector('[data-ref-work-done-form]');
  if (!form) return;
  const collapse = container => {
    const cards = [...container.querySelectorAll('[data-ref-activity-card]')];
    if (cards.length < 2) return;
    cards.forEach((card, i) => {
      const body = card.querySelector('[data-ref-activity-body]');
      const toggle = card.querySelector('[data-ref-toggle-activity]');
      if (!body) return;
      const open = i === cards.length - 1;
      body.classList.toggle('hidden', !open);
      if (toggle) toggle.textContent = open ? 'Collapse' : 'Expand';
    });
    cards[cards.length - 1].scrollIntoView({behavior:'smooth',block:'start'});
  };
  form.addEventListener('click', e => {
    const button = e.target.closest('[data-ref-add-activity]');
    if (!button) return;
    const container = document.getElementById(button.dataset.refContainerId);
    if (!container) return;
    const before = container.querySelectorAll('[data-ref-activity-card]').length;
    // Repeater and validation handlers execute first; only collapse if a card was actually added.
    setTimeout(() => {
      if (container.querySelectorAll('[data-ref-activity-card]').length > before) collapse(container);
    }, 50);
  }, true);
})();
</script>

<script>
window.RAVION_WORK_RESOURCES = @json($works->map(fn ($work) => ['materials' => $work['materials_used'] ?? [], 'machinery' => $work['machinery_used'] ?? []]));
</script>
<script src="{{ asset('js/ravion-work-resources.js') }}?v=20261230-labour-by-name"></script>

<script>
(() => {
 const form=document.querySelector('[data-ref-work-done-form]'); if(!form)return;
 const project=form.querySelector('[data-ref-project-field]'), url=form.dataset.bibleOperationsUrl;
 const fields=['stage','trade','assembly','element','work-item','operation'];
 const selectors=fields.map(f=>'[data-bible-'+f+']');
 const versions=new WeakMap();
 const all=()=>[...form.querySelectorAll('[data-bible-picker]')];
 const norm=x=>String(x??'');
 const unique=(ops,key,label)=>[...new Map(ops.filter(o=>norm(o[key])!=='').map(o=>[norm(o[key]),{id:norm(o[key]),label:norm(o[label]??o[key])}])).values()].sort((a,b)=>a.label.localeCompare(b.label));
 // Work stages keep the order of the work on site, as in the stage master. The other lists are alphabetical.
 const stages=ops=>unique(ops,'stage_id','stage_name').sort((a,b)=>Number(a.id)-Number(b.id));
 function fill(el,values,placeholder,keep) {
   el.replaceChildren(new Option(placeholder,''));
   values.forEach(x=>el.add(new Option(x.label,x.id)));
   el.value=keep && [...el.options].some(o=>o.value===keep)?keep:'';
 }
 function assign(p,op) {
   const sel=p.querySelector('[data-bible-operation]'),hidden=p.querySelector('[data-bible-id]');
   sel.value=op?norm(op.id):''; hidden.value=sel.value;
   const unit=p.closest('[data-ref-activity-card]')?.querySelector('[data-ref-canonical-unit-field]');
   if(unit && op?.unit){const u=norm(op.unit);if(![...unit.options].some(o=>o.value===u))unit.add(new Option(u,u));unit.value=u;unit.dispatchEvent(new Event('change',{bubbles:true}));}
 }
 async function refresh(p,changed=-1) {
   const v=(versions.get(p)||0)+1;versions.set(p,v);
   const selects=selectors.map(s=>p.querySelector(s));
   const saved=changed===-2?selects.map(()=>''):selects.map(s=>s.value), hidden=p.querySelector('[data-bible-id]'), previous=changed===-2?'':hidden.value;
   const message=p.querySelector('[data-bible-message]');
   if(changed>=0){for(let i=changed+1;i<selects.length;i++)saved[i]='';hidden.value='';}
   // The work available depends on the project, so nothing can be chosen before it.
   [...selects,p.querySelector('[data-bible-search]')].forEach(el=>{el.disabled=!project.value;});
   if(!project.value){message.textContent='Select a project first.';selects.forEach(s=>fill(s,[],'Select project first',''));return;}
   message.textContent='Loading available operations...';
   const params=new URLSearchParams({project_id:project.value});
   const search=p.querySelector('[data-bible-search]').value.trim();if(search)params.set('search',search);
   try {
     const response=await fetch(url+'?'+params,{headers:{Accept:'application/json'},credentials:'same-origin'});
     if(!response.ok)throw new Error('Unable to load operations ('+response.status+')');
     const data=await response.json();if(!p.isConnected||versions.get(p)!==v)return;
     const ops=data.operations||[];
     const specs=[['stage_id','stage_name','All stages'],['trade','trade','All trades'],['assembly_id','assembly_name','All assemblies'],['element','element','All elements'],['work_item_id','work_item_name','All work items']];
     let filtered=ops;
     specs.forEach(([key,label,placeholder],i)=>{
       fill(selects[i],i===0?stages(filtered):unique(filtered,key,label),placeholder,saved[i]);
       if(selects[i].value)filtered=filtered.filter(o=>norm(o[key])===selects[i].value);
     });
     const options=filtered.map(o=>({id:norm(o.id),label:[o.name].filter(Boolean).join(' — ')}));
     fill(selects[5],options,'Select micro operation',saved[5]||(changed===-1?previous:''));
     const op=filtered.find(o=>norm(o.id)===selects[5].value);assign(p,op);
     message.textContent=filtered.length+' matching available operations. '+(ops.length>=5000?'Refine your search.':'');
     p._workOperations=ops;
   } catch(e){message.textContent=e.message;fill(selects[5],[],'Unable to load','');hidden.value='';}
 }
 function selectSearch(p,op){
   const values=[op.stage_id,op.trade,op.assembly_id,op.element,op.work_item_id,op.id];
   selectors.forEach((s,i)=>{const el=p.querySelector(s);const value=norm(values[i]);if(value && ![...el.options].some(o=>o.value===value))el.add(new Option(value,value));el.value=value;});
   assign(p,op);
 }
 form.addEventListener('change',e=>{
   const p=e.target.closest('[data-bible-picker]');if(!p)return;
   const i=selectors.findIndex(s=>e.target.matches(s));
   if(i===5){const op=(p._workOperations||[]).find(o=>norm(o.id)===e.target.value);assign(p,op);return;}
   if(i>=0)refresh(p,i);
 });
 const delays=new WeakMap();
 form.addEventListener('input',e=>{if(!e.target.matches('[data-bible-search]'))return;const p=e.target.closest('[data-bible-picker]');clearTimeout(delays.get(p));delays.set(p,setTimeout(async()=>{
   // Search results are loaded without restricting the hierarchy; selecting one fills every level.
   await refresh(p,-2);
   const term=e.target.value.trim();if(!term)return;
   const ops=p._workOperations||[];
   const list=p.querySelector('[data-bible-operation]');
   fill(list,ops.map(o=>({id:norm(o.id),label:[o.stage_name,o.trade,o.element,o.name].filter(Boolean).join(' / ')})),'Choose search result','');
 },250));});
 form.addEventListener('change',e=>{if(!e.target.matches('[data-bible-operation]'))return;const p=e.target.closest('[data-bible-picker]');const op=(p._workOperations||[]).find(o=>norm(o.id)===e.target.value);if(op)selectSearch(p,op);});
 project.addEventListener('change',()=>all().forEach(p=>{p.querySelector('[data-bible-id]').value='';p.querySelector('[data-bible-search]').value='';refresh(p,-2);}));
 const container=document.getElementById('work-activity-container');
 if(container)new MutationObserver(records=>{for(const record of records)for(const node of record.addedNodes){if(node.nodeType!==1)continue;const p=node.matches?.('[data-bible-picker]')?node:node.querySelector?.('[data-bible-picker]');if(p)refresh(p,-2);}}).observe(container,{childList:true,subtree:true});
 all().forEach(p=>refresh(p,-1));
})();
</script>

@endsection
