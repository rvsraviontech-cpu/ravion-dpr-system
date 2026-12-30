import { request } from './product-api';
import materialEntry from './material-entry';

/*
| Material Dispatch form. Material is picked from what the site still needs, added by
| hand (Head Office or warehouse), or taken from the stock of the sending site.
*/

const SITE = 'SITE';
const round = value => Number(value.toFixed(3));

function node(tag, className, text = '') {
    const made = document.createElement(tag);
    made.className = className;
    made.textContent = text;
    return made;
}

const describe = item => [item.variant_name, item.specification_text || item.specification_name, item.grade_name, item.brand_name]
    .filter((part, index, all) => part && all.indexOf(part) === index).join(' · ');

export default function setupMaterialDispatchForm() {
    const form = document.getElementById('material-dispatch-form');
    if (!form) return;

    const byId = id => document.getElementById(id);
    const project = byId('project_id');
    const sourceProject = byId('source_project_id');
    const from = byId('dispatch_from');
    const lists = { needed: byId('needed-list'), stock: byId('stock-list') };
    let needed = []; // Items of the approved requirements, with "needed".
    let stock = []; // Stock of the sending site, with "available".
    const turns = { needed: 0, stock: 0 };
    let ready = false;

    const sourceType = () => form.querySelector('[name="source_type"]:checked').value;
    const fromSite = () => sourceType() === SITE;

    const entry = materialEntry(form, {
        quantityKey: 'dispatched_quantity',
        inputKeys: [
            'material_requirement_item_id', 'material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id',
            'specification_text', 'brand_master_id', 'dispatched_quantity', 'unit_master_id', 'remarks',
        ],
        onChange: () => { if (ready) render(); },
    });

    const listed = test => entry.items().filter(test).reduce((sum, item) => sum + Number(item.dispatched_quantity || 0), 0);
    const leftNeeded = item => round(item.needed - listed(row => String(row.material_requirement_item_id) === String(item.material_requirement_item_id)));
    const COLUMNS = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id'];
    const sameMaterial = (a, b) => COLUMNS.every(key => String(a[key] || '') === String(b[key] || ''));
    const leftInStock = row => round(row.available - listed(item => sameMaterial(item, row)));

    /** The requirement a stock item can supply: same product and unit, and nothing that contradicts it. */
    const matches = row => needed.filter(item => leftNeeded(item) > 0
        && String(item.material_type_id) === String(row.material_type_id)
        && String(item.unit_master_id) === String(row.unit_master_id)
        && ['material_variant_id', 'material_grade_id', 'brand_master_id'].every(key => !item[key] || String(item[key]) === String(row[key] || '')));

    /* ---------------------------------------------------------- The lists */

    function row(item, note, limit, suggested, onAdd) {
        const line = node('div', 'flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2.5 sm:px-5');
        const text = node('div', 'min-w-0 flex-1 basis-52');
        text.append(node('div', 'break-words text-sm font-semibold text-gray-900', item.product_name));
        if (describe(item)) text.append(node('div', 'break-words text-xs text-gray-600', describe(item)));
        text.append(node('div', 'text-xs font-semibold text-accent', note));

        const input = node('input', 'h-10 w-28 rounded-lg border-gray-300 text-right text-sm font-semibold');
        Object.assign(input, { type: 'number', inputMode: 'decimal', min: '0', step: '0.001', value: suggested || '', placeholder: '0' });
        input.setAttribute('aria-label', `Quantity of ${item.product_name}`);
        const add = node('button', 'btn btn-secondary', 'Add');
        add.type = 'button';

        const submit = () => {
            const quantity = Number(input.value);
            if (!(quantity > 0)) return input.focus();
            if (quantity > limit + 0.0005) {
                input.setCustomValidity(`At most ${limit} ${item.unit_name}.`);
                input.reportValidity();
                return undefined;
            }
            return onAdd(quantity);
        };
        input.addEventListener('input', () => input.setCustomValidity(''));
        input.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); submit(); } });
        add.addEventListener('click', submit);
        line.append(text, input, node('span', 'w-10 text-sm font-semibold text-gray-700', item.unit_name || ''), add);
        return line;
    }

    function render() {
        const open = needed.filter(item => leftNeeded(item) > 0);
        byId('needed-section').hidden = fromSite() || !project.value;
        lists.needed.replaceChildren(...open.map(item => row(item,
            `${item.source_label} needs ${leftNeeded(item)} ${item.unit_name}`, leftNeeded(item), leftNeeded(item),
            quantity => entry.add({ ...item, id: null, fixed: true, dispatched_quantity: quantity, remarks: '' }))));
        byId('needed-empty').hidden = open.length > 0;

        byId('stock-section').hidden = !fromSite() || !sourceProject.value;
        const search = byId('stock-search').value.trim().toLowerCase();
        const inStock = stock.filter(item => leftInStock(item) > 0);
        const shown = inStock
            .filter(item => !search || `${item.product_name} ${describe(item)}`.toLowerCase().includes(search))
            .sort((a, b) => matches(b).length - matches(a).length);
        lists.stock.replaceChildren(...shown.map(item => {
            const [wanted] = matches(item);
            const left = leftInStock(item);
            return row(item,
                `${left} ${item.unit_name} in stock${wanted ? ` · ${wanted.source_label} needs ${leftNeeded(wanted)}` : ''}`, left,
                wanted ? Math.min(left, leftNeeded(wanted)) : '', quantity => addFromStock(item, wanted, quantity));
        }));
        byId('stock-search').hidden = stock.length < 6;
        byId('stock-empty').hidden = shown.length > 0;
        byId('stock-empty').textContent = inStock.length ? 'No stock item matches the search.' : 'This site has nothing more in stock.';

        byId('material-entry').hidden = fromSite();
    }

    /** What a requirement needs is supplied first; anything above it goes along without a requirement. */
    function addFromStock(item, wanted, quantity) {
        const forNeed = wanted ? Math.min(quantity, leftNeeded(wanted)) : 0;
        const base = { ...item, id: null, fixed: true, from_stock: true, remarks: '' };
        const rows = [];
        if (forNeed > 0) {
            rows.push({
                ...base,
                dispatched_quantity: forNeed,
                material_requirement_item_id: wanted.material_requirement_item_id,
                source_label: wanted.source_label,
            });
        }
        if (quantity - forNeed > 0.0005) rows.push({ ...base, dispatched_quantity: round(quantity - forNeed) });
        entry.add(...rows);
    }

    async function load(kind, url) {
        const turn = ++turns[kind];
        const empty = byId(`${kind}-empty`);
        if (kind === 'needed') needed = [];
        else stock = [];
        render();
        if (!url) return;
        empty.textContent = 'Loading…';
        try {
            const answer = await request(url);
            if (turn !== turns[kind]) return;
            if (kind === 'needed') needed = answer.requirements.flatMap(requirement => requirement.items);
            else stock = answer.stock;
            byId('needed-empty').textContent = 'Nothing is pending from approved requirements of this site.';
            render();
        } catch (error) {
            if (turn === turns[kind]) empty.textContent = error.message;
        }
    }

    function loadNeeded() {
        const url = new URL(form.dataset.requirementsUrl, window.location.href);
        url.searchParams.set('project_id', project.value);
        if (form.dataset.dispatch) url.searchParams.set('except_dispatch_id', form.dataset.dispatch);
        load('needed', project.value ? url : null);
    }

    const loadStock = () => load('stock', fromSite() && sourceProject.value
        ? form.dataset.stockUrl.replace('__PROJECT__', encodeURIComponent(sourceProject.value)) : null);

    /* ------------------------------------------------------------ Sender */

    function showSource() {
        const site = fromSite();
        byId('source-site-field').hidden = !site;
        sourceProject.required = site;
        sourceProject.disabled = !site;
        byId('dispatch-from-field').hidden = site;
        from.disabled = site;
        from.required = !site;
        [...sourceProject.options].forEach(option => { option.disabled = Boolean(option.value) && option.value === project.value; });
        if (sourceProject.value && sourceProject.value === project.value) sourceProject.value = '';
        render();
    }

    form.querySelectorAll('[name="source_type"]').forEach(radio => radio.addEventListener('change', () => {
        const names = [...form.querySelectorAll('[data-default-from]')].map(input => input.dataset.defaultFrom);
        if (!from.value.trim() || names.includes(from.value.trim())) from.value = radio.dataset.defaultFrom || '';
        // Stock of a site and material of a store are not the same thing.
        entry.removeWhere(item => (radio.value === SITE ? !item.from_stock : item.from_stock));
        showSource();
        loadStock();
    }));

    sourceProject.addEventListener('change', () => {
        entry.removeWhere(item => item.from_stock);
        loadStock();
    });

    project.addEventListener('change', () => {
        entry.removeWhere(item => item.material_requirement_item_id);
        const address = byId('delivery_address');
        const locations = [...project.options].map(option => option.dataset.location).filter(Boolean);
        if (!address.value.trim() || locations.includes(address.value.trim())) address.value = project.selectedOptions[0]?.dataset.location || '';
        showSource();
        loadNeeded();
        loadStock();
    });
    byId('stock-search').addEventListener('input', render);

    if (fromSite()) entry.items().forEach(item => { item.from_stock = true; });
    ready = true;
    showSource();
    loadNeeded();
    loadStock();
}
