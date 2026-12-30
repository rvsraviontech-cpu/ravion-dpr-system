(() => {
'use strict';
const form=document.querySelector('[data-ref-work-done-form]');if(!form)return;
const saved=window.RAVION_WORK_RESOURCES||[]; // What was saved, or typed before an error, by activity.
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const cls='w-full min-w-0 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm';
let inventory=[],inventoryLoaded=false,requestId=0;
const cardIndex = panel => {
 const card = panel.closest('[data-ref-activity-card]');
 if (!card) return null;
 const primary = card.querySelector('[data-bible-id], [data-canonical-id], [name$="[quantity_completed]"]');
 const match = primary?.name?.match(/^works\[(\d+)\]/);
 if (match) return match[1];
 const fallback = [...card.querySelectorAll('[name]')].map(el => el.name.match(/^works\[(\d+)\]/)).find(Boolean);
 return fallback ? fallback[1] : null;
};
const matLabel=m=>[m.material_type_name,m.brand_name,m.specification_name,m.grade_name,m.unit_name].filter(Boolean).join(' / ');
const opts=(items,placeholder)=>'<option value="">'+esc(placeholder)+'</option>'+items.map(x=>'<option value="'+esc(x.id)+'">'+esc(x.name)+'</option>').join('');
const materialOptions=()=>opts(inventory.map(m=>({id:m.stock_key,name:matLabel(m)+' — Available: '+m.available_qty})),'Select in-stock material');
function setup(panel){if(panel.dataset.resourceReady)return;panel.dataset.resourceReady='1';
 const holder=panel.querySelector('[data-ref-reported-material-rows]');
 holder.className='mt-3';holder.innerHTML=`<div class="rwd-entry-row rwd-entry-three rounded-lg border border-slate-200 bg-slate-50 p-2"><label class="text-xs font-semibold text-slate-700">Material / Variant<select class="${cls}" data-entry-select></select></label><label class="text-xs font-semibold text-slate-700">Quantity reported<input class="${cls}" data-entry-qty type="number" min="0.001" step="0.001" placeholder="Quantity"></label><button type="button" data-entry-add class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700">+ Add Material</button></div><div class="mt-3 overflow-x-auto"><table class="w-full min-w-[510px] border-collapse text-left text-sm"><thead class="bg-slate-100 text-slate-700"><tr><th class="p-2">Material / Variant</th><th class="p-2 text-right">Available</th><th class="p-2 text-right">Reported Used</th><th class="p-2 text-center">Action</th></tr></thead><tbody data-entry-body><tr data-empty><td colspan="4" class="p-3 text-center text-slate-500">No materials added yet.</td></tr></tbody></table></div>`;
 panel.querySelector('[data-entry-select]').innerHTML=materialOptions();
 panel.querySelector('[data-entry-add]').addEventListener('click',()=>add(panel));
 panel.querySelector('[data-entry-qty]').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();add(panel);}});
 panel.querySelector('[data-entry-body]').addEventListener('click',e=>{const btn=e.target.closest('[data-entry-remove]');if(!btn)return;btn.closest('[data-entry-row]').remove();renumber(panel);});
}
function renumber(panel){const i=cardIndex(panel);if(i===null){console.error('Work Done: missing activity index for resource row');return;}const rows=[...panel.querySelectorAll('[data-entry-row]')];rows.forEach((tr,n)=>{tr.querySelector('[data-saved-key]').name=`works[${i}][materials_used][${n}][stock_key]`;tr.querySelector('[data-saved-qty]').name=`works[${i}][materials_used][${n}][quantity]`;});panel.querySelector('[data-empty]')?.classList.toggle('hidden',rows.length>0);summary();}
function summary(){const el=form.querySelector('[data-ref-summary="materials"]');if(el)el.textContent=form.querySelectorAll('[data-ref-reported-materials] [data-entry-row]').length;}
function addRow(panel,key,qty){const tr=document.createElement('tr');tr.dataset.entryRow='1';tr.className='border-b border-slate-200';tr.innerHTML=`<td class="p-2 font-medium text-slate-800"><span data-label></span><input type="hidden" data-saved-key value="${esc(key)}"></td><td class="p-2 text-right" data-available></td><td class="p-2 text-right font-semibold" data-shown-qty>${esc(qty)}</td><td class="p-2 text-center"><input type="hidden" data-saved-qty value="${esc(qty)}"><button type="button" data-entry-remove class="rounded border border-red-200 px-2 py-1 text-xs text-red-700">Remove</button></td>`;panel.querySelector('[data-entry-body]').appendChild(tr);describe(tr);}
/** The name and stock of a row, which are known once the stock of the site has loaded. */
function describe(tr){const stock=inventory.find(m=>m.stock_key===tr.querySelector('[data-saved-key]').value);tr.querySelector('[data-label]').textContent=stock?matLabel(stock):(inventoryLoaded?'Material that is not in stock on this date':'Loading…');tr.querySelector('[data-available]').textContent=stock?stock.available_qty:'—';}
function add(panel){const select=panel.querySelector('[data-entry-select]'),qtyEl=panel.querySelector('[data-entry-qty]'),key=select.value,qty=Number(qtyEl.value);if(!key||!Number.isFinite(qty)||qty<=0){alert('Select an in-stock material and enter a valid quantity.');return;}
 const existing=[...panel.querySelectorAll('[data-entry-row]')].find(tr=>tr.querySelector('[data-saved-key]').value===key);
 const combined=qty+(existing?Number(existing.querySelector('[data-saved-qty]').value):0);
 const stock=inventory.find(m=>m.stock_key===key);
 if(!stock||combined>Number(stock.available_qty)+0.000001){alert(!stock?'This material is not in available inventory. Receive it through Material Tracking first.':'Reported quantity exceeds available stock ('+stock.available_qty+').');return;}
 if(existing){existing.querySelector('[data-saved-qty]').value=combined;existing.querySelector('[data-shown-qty]').textContent=combined;}
 else addRow(panel,key,qty);
 renumber(panel);select.value='';qtyEl.value='';select.focus();}
const MACHINE_CATALOG={"Earthmoving & Excavation":{"Excavators":["Hydraulic Excavator","Mini Excavator","Backhoe Loader (JCB)","Long Reach Excavator","Trencher"],"Loading & Grading":["Wheel Loader","Skid Steer Loader","Bulldozer","Motor Grader","Soil Compactor"],"Transport":["Tipper Truck","Dumper","Tractor with Trailer","Water Tanker","Pickup Truck"]},"Concrete & RCC":{"Mixing":["Concrete Mixer","Mini Concrete Mixer","Transit Mixer","Batching Plant","Concrete Pump","Boom Placer"],"Compaction":["Needle Vibrator","Plate Vibrator","Surface Vibrator","Screed Vibrator"],"Finishing":["Power Trowel","Concrete Screed","Floor Grinder","Concrete Cutter","Core Cutting Machine"],"Rebar":["Bar Bending Machine","Bar Cutting Machine","Rebar Threading Machine","Rebar Straightening Machine"]},"Masonry & Plastering":{"Mixing & Application":["Mortar Mixer","Plaster Spraying Machine","Wall Chaser","Tile Adhesive Mixer"],"Cutting":["Block Cutting Machine","Brick Cutting Machine","Tile Cutting Machine","Stone Cutting Machine","Marble Cutter"],"Access":["Scissor Lift","Boom Lift","Material Hoist"]},"Compaction & Roadworks":{"Compactors":["Plate Compactor","Tamping Rammer","Vibratory Roller","Walk Behind Roller","Road Roller"],"Paving":["Asphalt Paver","Bitumen Sprayer","Road Cutting Machine"]},"Lifting & Handling":{"Cranes":["Mobile Crane","Tower Crane","Hydra Crane","Crawler Crane"],"Hoists":["Builder Hoist","Chain Pulley Block","Electric Hoist","Winch"],"Handling":["Forklift","Pallet Truck","Wheelbarrow","Material Trolley"]},"Power & Electrical":{"Generators":["Diesel Generator","Portable Generator","Inverter Generator"],"Power Tools":["Electric Drill","Rotary Hammer Drill","Demolition Hammer","Angle Grinder","Impact Wrench","Cut Off Machine","Welding Machine"],"Lighting":["Tower Light","Flood Light","Temporary Distribution Board"]},"Water & Plumbing":{"Pumps":["Dewatering Pump","Submersible Pump","Water Transfer Pump","Pressure Booster Pump","Sewage Pump"],"Pipe Work":["Pipe Threading Machine","Pipe Welding Machine","Pipe Cutting Machine","Hydrostatic Test Pump"]},"Finishing & Interiors":{"Painting":["Airless Paint Sprayer","Paint Mixer","Wall Sander"],"Carpentry":["Circular Saw","Table Saw","Jigsaw","Planer","Nail Gun"],"Flooring":["Tile Vibrator","Floor Polishing Machine","Marble Polishing Machine","Grout Mixer"]},"Scaffolding & Access":{"Access Equipment":["Mobile Scaffolding Tower","Suspended Platform","Aluminium Ladder","Extension Ladder","Scissor Lift Platform"]},"Survey & Testing":{"Survey":["Total Station","Auto Level","Laser Level","Theodolite","GPS Survey Receiver"],"Testing":["Cube Testing Machine","Rebound Hammer","Cover Meter","Moisture Meter","Concrete Slump Cone"]},"Site Utilities & Safety":{"Utilities":["Air Compressor","Pressure Washer","Industrial Vacuum Cleaner","Portable Blower"],"Safety":["Gas Detector","Ventilation Fan","Fire Pump","Rescue Tripod"]}};
const machineCategories=()=>Object.keys(MACHINE_CATALOG);
const machineSubcategories=c=>Object.keys(MACHINE_CATALOG[c]||{});
const machineNames=(c,sub)=>MACHINE_CATALOG[c]?.[sub]||[];
const machineOption=(values,label)=>'<option value="">'+esc(label)+'</option>'+values.map(x=>'<option value="'+esc(x)+'">'+esc(x)+'</option>').join('');
function machineSync(panel,from){
 const cat=panel.querySelector('[data-machine-category]'),sub=panel.querySelector('[data-machine-subcategory]'),eq=panel.querySelector('[data-machine-equipment]'),search=panel.querySelector('[data-machine-search]');
 if(from==='search'){
  const q=search.value.trim().toLowerCase();
  const match=q?Object.entries(MACHINE_CATALOG).flatMap(([c,subs])=>Object.entries(subs).flatMap(([ss,names])=>names.map(name=>({c,ss,name})))).find(x=>x.name.toLowerCase()===q):null;
  if(match){cat.value=match.c;sub.innerHTML=machineOption(machineSubcategories(match.c),'Select subcategory');sub.value=match.ss;eq.innerHTML=machineOption(machineNames(match.c,match.ss),'Select equipment');eq.value=match.name;}
  return;
 }
 if(from==='category'){sub.innerHTML=machineOption(machineSubcategories(cat.value),'Select subcategory');eq.innerHTML=machineOption([],'Select equipment');search.value='';}
 if(from==='subcategory'){eq.innerHTML=machineOption(machineNames(cat.value,sub.value),'Select equipment');search.value='';}
 if(from==='equipment'){search.value=eq.value;}
}

function setupMachinery(panel){
 if(panel.dataset.machineryReady)return;panel.dataset.machineryReady='1';
 const holder=panel.querySelector('[data-ref-machinery-rows]');
 holder.innerHTML=`<div class="rwd-machine-filters rounded-lg border border-slate-200 bg-slate-50 p-2">
 <label class="text-xs font-semibold text-slate-700">Search equipment<input type="search" data-machine-search list="rwd-machines-${cardIndex(panel)}" autocomplete="off" class="${cls}" placeholder="Search by equipment name"></label>
 <datalist id="rwd-machines-${cardIndex(panel)}">${Object.values(MACHINE_CATALOG).flatMap(subs=>Object.values(subs).flat()).map(n=>'<option value="'+esc(n)+'"></option>').join('')}</datalist>
 <label class="text-xs font-semibold text-slate-700">Category<select data-machine-category class="${cls}"></select></label>
 <label class="text-xs font-semibold text-slate-700">Subcategory<select data-machine-subcategory class="${cls}"></select></label>
 <label class="text-xs font-semibold text-slate-700">Equipment<select data-machine-equipment class="${cls}"></select></label></div>
 <div class="rwd-entry-row rwd-entry-machinery rounded-lg border border-slate-200 bg-slate-50 p-2 mt-2">
 <label class="text-xs font-semibold text-slate-700">Selected equipment<input type="text" maxlength="200" data-machine-name class="${cls}" placeholder="Choose from search or dropdown" readonly></label>
 <label class="text-xs font-semibold text-slate-700">Quantity<input type="number" min="1" max="10000" step="1" data-machine-qty class="${cls}" placeholder="Nos"></label>
 <label class="text-xs font-semibold text-slate-700">Operating hours<input type="number" min="0" max="24" step="0.5" data-machine-hours class="${cls}" placeholder="Optional"></label>
 <button type="button" data-machine-add class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700">+ Add Equipment</button></div>
 <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[520px] border-collapse text-left text-sm"><thead class="bg-slate-100 text-slate-700"><tr><th class="p-2">Equipment</th><th class="p-2 text-right">Quantity</th><th class="p-2 text-right">Operating Hours</th><th class="p-2 text-center">Action</th></tr></thead><tbody data-machine-body><tr data-machine-empty><td colspan="4" class="p-3 text-center text-slate-500">No equipment added yet.</td></tr></tbody></table></div>`;
 const cat=panel.querySelector('[data-machine-category]'),sub=panel.querySelector('[data-machine-subcategory]'),eq=panel.querySelector('[data-machine-equipment]'),search=panel.querySelector('[data-machine-search]'),name=panel.querySelector('[data-machine-name]');
 cat.innerHTML=machineOption(machineCategories(),'Select category');sub.innerHTML=machineOption([],'Select subcategory');eq.innerHTML=machineOption([],'Select equipment');
 cat.addEventListener('change',()=>{machineSync(panel,'category');name.value='';});
 sub.addEventListener('change',()=>{machineSync(panel,'subcategory');name.value='';});
 eq.addEventListener('change',()=>{machineSync(panel,'equipment');name.value=eq.value;});
 search.addEventListener('change',()=>{machineSync(panel,'search');name.value=eq.value;});
 search.addEventListener('input',()=>{const exact=search.value.trim().toLowerCase();const found=Object.values(MACHINE_CATALOG).flatMap(subs=>Object.values(subs).flat()).find(n=>n.toLowerCase()===exact);if(found){machineSync(panel,'search');name.value=eq.value;}else{name.value='';}});
 panel.querySelector('[data-machine-add]').addEventListener('click',()=>addMachinery(panel));
 holder.addEventListener('click',e=>{const btn=e.target.closest('[data-machine-remove]');if(!btn)return;btn.closest('[data-machine-row]').remove();renumberMachinery(panel);});
}
function renumberMachinery(panel){const i=cardIndex(panel);if(i===null){console.error('Work Done: missing activity index for machinery row');return;}const rows=[...panel.querySelectorAll('[data-machine-row]')];rows.forEach((tr,n)=>{tr.querySelector('[data-machine-saved-name]').name=`works[${i}][machinery_used][${n}][equipment_name]`;tr.querySelector('[data-machine-saved-qty]').name=`works[${i}][machinery_used][${n}][quantity]`;tr.querySelector('[data-machine-saved-hours]').name=`works[${i}][machinery_used][${n}][operating_hours]`;});panel.querySelector('[data-machine-empty]')?.classList.toggle('hidden',rows.length>0);}
function addMachineryRow(panel,name,qty,hours){const tr=document.createElement('tr');tr.dataset.machineRow='1';tr.className='border-b border-slate-200';tr.innerHTML=`<td class="p-2 font-medium text-slate-800">${esc(name)}<input type="hidden" data-machine-saved-name value="${esc(name)}"></td><td class="p-2 text-right">${esc(qty)}<input type="hidden" data-machine-saved-qty value="${esc(qty)}"></td><td class="p-2 text-right">${hours===''?'—':esc(hours)}<input type="hidden" data-machine-saved-hours value="${esc(hours)}"></td><td class="p-2 text-center"><button type="button" data-machine-remove class="rounded border border-red-200 px-2 py-1 text-xs text-red-700">Remove</button></td>`;
 panel.querySelector('[data-machine-body]').appendChild(tr);}
function addMachinery(panel){const nameEl=panel.querySelector('[data-machine-name]'),qtyEl=panel.querySelector('[data-machine-qty]'),hoursEl=panel.querySelector('[data-machine-hours]');const name=nameEl.value.trim(),qty=Number(qtyEl.value),hours=hoursEl.value===''?'':Number(hoursEl.value);
 if(!name||name.length>200||!Number.isInteger(qty)||qty<1||qty>10000||hours!==''&&(!Number.isFinite(hours)||hours<0||hours>24)){alert('Enter equipment name, a valid whole-number quantity, and optional hours between 0 and 24.');return;}
 addMachineryRow(panel,name,qty,hours);renumberMachinery(panel);nameEl.value='';qtyEl.value='';hoursEl.value='';panel.querySelector('[data-machine-equipment]').value='';panel.querySelector('[data-machine-search]').value='';panel.querySelector('[data-machine-search]').focus();}
function prepare(){form.querySelectorAll('[data-ref-reported-materials]').forEach(setup);form.querySelectorAll('[data-ref-machinery-panel]').forEach(setupMachinery);}

function restore(){[...form.querySelectorAll('[data-ref-activity-card]')].forEach((card,i)=>{const values=saved[i];if(!values)return;
 const materials=card.querySelector('[data-ref-reported-materials]'),machinery=card.querySelector('[data-ref-machinery-panel]');
 Object.values(values.materials).forEach(r=>addRow(materials,r.stock_key,r.quantity));renumber(materials);
 Object.values(values.machinery).forEach(r=>addMachineryRow(machinery,r.equipment_name,r.quantity,r.operating_hours??''));renumberMachinery(machinery);});}

async function load(){const seq=++requestId,project=form.querySelector('[data-ref-project-field]')?.value,date=form.querySelector('[data-ref-work-date-field]')?.value;inventory=[];inventoryLoaded=false;let problem='';
 if(project){try{const u=new URL(form.dataset.refMaterialsUrl,location.origin);u.searchParams.set('project_id',project);if(date)u.searchParams.set('work_date',date);const res=await fetch(u,{headers:{Accept:'application/json'}});if(!res.ok)throw Error('Inventory lookup failed ('+res.status+')');const data=await res.json();if(seq!==requestId)return;inventory=data.data||[];inventoryLoaded=true;}catch(e){problem=e.message;}}
 if(seq!==requestId)return;prepare();form.querySelectorAll('[data-ref-reported-materials] [data-entry-row]').forEach(describe);
 form.querySelectorAll('[data-ref-reported-materials]').forEach(p=>{p.querySelector('[data-entry-select]').innerHTML=materialOptions();p.querySelector('[data-ref-reported-material-message]').textContent=problem||(project?inventory.length+' material variants in stock. Reporting does not deduct inventory.':'Select project to load stock.');});}
form.addEventListener('change',e=>{if(e.target.matches('[data-ref-project-field],[data-ref-work-date-field]'))load();});
form.addEventListener('submit',e=>{prepare();form.querySelectorAll('[data-ref-reported-materials]').forEach(renumber);form.querySelectorAll('[data-ref-machinery-panel]').forEach(renumberMachinery);if([...new FormData(form).keys()].some(k=>/^works\[(?:undefined|__INDEX__|null)\]/.test(k))){e.preventDefault();alert('A work activity has an invalid index. Please refresh and try again.');return;}if(inventoryLoaded)for(const panel of form.querySelectorAll('[data-ref-reported-materials]')){for(const tr of panel.querySelectorAll('[data-entry-row]')){const stock=inventory.find(m=>m.stock_key===tr.querySelector('[data-saved-key]').value);if(!stock||Number(tr.querySelector('[data-saved-qty]').value)>Number(stock.available_qty)){e.preventDefault();alert('Material reported usage is no longer within available stock. Refresh and check the material.');return;}}}});
const observer=new MutationObserver(prepare);const container=document.getElementById('work-activity-container');if(container)observer.observe(container,{childList:true});prepare();restore();load();
})();
