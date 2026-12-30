import { request } from './product-api';
import siteFields from './site-fields';

/*
| Material Consumed form. Choosing a project shows its stock; the engineer types what was
| used beside each material. Only lines with a quantity are sent with the form.
*/

const MATERIAL = ['material_type_id', 'material_variant_id', 'brand_master_id', 'material_specification_id', 'material_grade_id', 'unit_master_id'];
const ENTERED = ['activity_division_id', 'activity_id', 'quantity_consumed', 'wastage_quantity', 'wastage_reason', 'remarks'];
const FIRST_SHOWN = 10;
const TOLERANCE = 0.0005;

const number = value => Number(value || 0);
const show = value => String(Number(value.toFixed(3)));
const keyOf = item => MATERIAL.map(column => item[column] || 0).join(':');

/** Division and activity dropdowns: the activities follow the division. */
function workSelects(division, activity, data, placeholder) {
    const fillActivities = chosen => {
        const rows = data.activities.filter(([, , divisionId]) => !division.value || String(divisionId) === division.value);
        activity.replaceChildren(new Option(placeholder, ''), ...rows.map(([id, name]) => new Option(name, id)));
        activity.value = rows.some(([id]) => String(id) === String(chosen)) ? chosen : '';
    };
    division.replaceChildren(new Option(placeholder, ''), ...data.divisions.map(([id, name]) => new Option(name, id)));
    division.addEventListener('change', () => fillActivities(activity.value));
    activity.addEventListener('change', () => {
        const row = data.activities.find(([id]) => String(id) === activity.value);
        if (row?.[2] && division.value !== String(row[2])) {
            division.value = String(row[2]);
            fillActivities(activity.value);
        }
    });
    return (divisionId, activityId) => {
        division.value = String(divisionId || '');
        fillActivities(String(activityId || ''));
    };
}

export default function setupMaterialConsumedForm() {
    const form = document.getElementById('material-consumed-form');
    if (!form) return;

    const find = selector => form.querySelector(selector);
    const data = JSON.parse(find('[data-form-data]').textContent);
    const project = find('[name="project_id"]');
    const date = find('[name="consumed_date"]');
    const list = find('[data-lines]');
    const template = find('[data-line-template]');
    const search = find('[data-search]');
    const group = find('[data-group]');
    const status = find('[data-status]');
    const work = { division: find('[data-work="division"]'), activity: find('[data-work="activity"]') };

    let lines = []; // { stock, key, node, fields, setWork }
    let workDone = [];
    let showAll = false;
    let turn = 0;
    let loaded = false;
    let waitingItems = data.items; // Shown once their stock has arrived.
    let currentProject = project.value;

    siteFields(form);
    const setWork = workSelects(work.division, work.activity, data, 'Select (optional)');

    /* ------------------------------------------------------------- Lines */

    const isEntered = line => number(line.fields.quantity_consumed.value) + number(line.fields.wastage_quantity.value) > 0;

    function makeLine(stock) {
        const node = template.content.firstElementChild.cloneNode(true);
        const part = name => node.querySelector(`[data-${name}]`);
        const fields = Object.fromEntries([...node.querySelectorAll('[data-field]')].map(field => [field.dataset.field, field]));
        const line = { stock, key: keyOf(stock), node, fields, own: ['', ''] };

        part('name').textContent = stock.product_name || 'Material';
        part('details').textContent = stock.details || '';
        part('details').hidden = !stock.details;
        part('unit').textContent = stock.unit_name || '';
        part('stock').textContent = `${show(Math.max(0, stock.usable_qty))} ${stock.unit_name || ''}`;
        part('waiting').textContent = stock.waiting_qty > 0 ? ` · ${show(stock.waiting_qty)} of it waits for PMO approval` : '';
        fields.quantity_consumed.setAttribute('aria-label', `Used quantity of ${[stock.product_name, stock.details].filter(Boolean).join(', ')}`);

        // The activity lists are long, so they are only filled for a line that is opened.
        line.setWork = (divisionId, activityId) => {
            line.own = [divisionId || '', activityId || ''];
            line.applyWork?.(...line.own);
        };
        const details = node.querySelector('details');
        details.addEventListener('toggle', () => {
            if (!details.open || line.applyWork) return;
            line.applyWork = workSelects(fields.activity_division_id, fields.activity_id, data, 'Same as the entry');
            line.applyWork(...line.own);
        });
        [fields.activity_division_id, fields.activity_id].forEach(select => select.addEventListener('change', () => {
            line.own = [fields.activity_division_id.value, fields.activity_id.value];
        }));
        node.addEventListener('input', refresh);
        node.addEventListener('change', refresh);
        part('split').addEventListener('click', () => {
            const copy = addAfter(line);
            copy.node.querySelector('details').open = true;
            refresh();
            copy.fields.quantity_consumed.focus();
        });
        return line;
    }

    /** The same material a second time, for another work. */
    function addAfter(line) {
        const copy = makeLine(line.stock);
        const last = lines.map(other => other.key).lastIndexOf(line.key);
        lines[last].node.after(copy.node);
        lines.splice(last + 1, 0, copy);
        return copy;
    }

    /** An empty line of this material, made when there is none. */
    function freeLine(item) {
        const same = lines.filter(line => line.key === keyOf(item));
        const free = same.find(line => !isEntered(line));
        if (free) return free;
        if (same.length) return addAfter(same[0]);

        // Entered before, but nothing of it is left in the stock any more.
        const line = makeLine({ product_name: 'Material that is no longer in stock', usable_qty: 0, available_qty: 0, waiting_qty: 0, ...item });
        lines.push(line);
        list.append(line.node);
        return line;
    }

    function fillLine(line, item) {
        ['quantity_consumed', 'wastage_quantity'].forEach(name => { line.fields[name].value = number(item[name]) || ''; });
        ['wastage_reason', 'remarks'].forEach(name => { line.fields[name].value = item[name] || ''; });
        const own = item.activity_division_id || item.activity_id;
        line.setWork(own ? item.activity_division_id : '', own ? item.activity_id : '');
        line.node.querySelector('details').open = Boolean(number(item.wastage_quantity) || item.remarks);
    }

    const ownItem = line => ({
        ...Object.fromEntries(MATERIAL.map(column => [column, line.stock[column] || ''])),
        product_name: line.stock.product_name,
        details: line.stock.details,
        unit_name: line.stock.unit_name,
        activity_division_id: line.own[0],
        activity_id: line.own[1],
        quantity_consumed: number(line.fields.quantity_consumed.value),
        wastage_quantity: line.fields.wastage_quantity.value,
        wastage_reason: line.fields.wastage_reason.value,
        remarks: line.fields.remarks.value,
    });

    /** What is sent: a line without its own work takes that of the entry. */
    const withWork = item => (item.activity_division_id || item.activity_id
        ? item : { ...item, activity_division_id: work.division.value, activity_id: work.activity.value });

    function enteredItems() {
        return loaded ? lines.filter(isEntered).map(ownItem) : waitingItems;
    }

    /* ----------------------------------------------------------- Showing */

    function read(line) {
        if (!isEntered(line)) return {};
        const { stock } = line;
        const show2 = value => `${show(value)} ${stock.unit_name || ''}`.trim();
        const taken = lines.filter(other => other.key === line.key)
            .reduce((sum, other) => sum + number(other.fields.quantity_consumed.value) + number(other.fields.wastage_quantity.value), 0);

        if (number(line.fields.wastage_quantity.value) > 0 && !line.fields.wastage_reason.value.trim()) {
            return { problem: 'Write why it was wasted.', field: line.fields.wastage_reason };
        }
        if (taken > stock.usable_qty + TOLERANCE) {
            return { over: `Only ${show2(Math.max(0, stock.usable_qty))} is in stock. Receive the rest first; until then this can only be saved as a draft.` };
        }
        return {
            text: `${show2(stock.usable_qty - taken)} left after this`,
            note: taken > stock.available_qty + TOLERANCE ? 'PMO has to approve its receipt first' : '',
        };
    }

    function refresh() {
        const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const filtering = words.length > 0 || group.value;
        let shown = 0;
        let matching = 0;

        lines.forEach(line => {
            const { stock, node } = line;
            const entered = isEntered(line);
            const text = `${stock.product_name} ${stock.details}`.toLowerCase();
            const matches = words.every(word => text.includes(word)) && (!group.value || stock.material_group === group.value);
            if (matches) matching += 1;
            const visible = entered || node.contains(document.activeElement) || (matches && (filtering || showAll || shown < FIRST_SHOWN));
            node.hidden = !visible;
            if (visible) shown += 1;
            node.toggleAttribute('data-entered', entered);

            const [ownDivision, ownActivity] = line.own;
            const ownWork = data.activities.find(([id]) => ownActivity && String(id) === String(ownActivity))
                || data.divisions.find(([id]) => ownDivision && String(id) === String(ownDivision));
            const workName = node.querySelector('[data-own-work]');
            workName.textContent = ownWork ? `For ${ownWork[1]}` : '';
            workName.hidden = !ownWork;

            const { problem, over, text: left, note } = read(line);
            const result = node.querySelector('[data-result]');
            result.textContent = problem || over || [left, note].filter(Boolean).join(' · ');
            result.className = `mt-1 text-sm ${problem || over ? 'font-semibold text-red-700' : note ? 'text-amber-800' : 'text-gray-600'}`;
            result.hidden = !result.textContent;
        });

        const more = find('[data-show-all]');
        more.hidden = !loaded || filtering || showAll || shown >= lines.length;
        more.textContent = `Show all ${lines.length} materials`;
        if (loaded) {
            status.textContent = lines.length === 0 ? 'Nothing is in stock at this site yet. Material Received puts material in stock.'
                : (filtering && matching === 0 ? 'No material in stock matches.' : '');
            status.hidden = !status.textContent;
        }
        writeInputs();
    }

    function writeInputs() {
        const items = enteredItems();
        find('[data-line-count]').textContent = items.length ? `${items.length} entered` : '';
        find('[data-inputs]').replaceChildren(...items.map(withWork).flatMap((item, index) => [...MATERIAL, ...ENTERED].map(column => {
            const input = document.createElement('input');
            Object.assign(input, { type: 'hidden', name: `items[${index}][${column}]`, value: item[column] ?? '' });
            return input;
        })));
        find('[data-form-problem]').hidden = true;
    }

    /* ----------------------------------------------------------- Loading */

    function say(text, retry = false) {
        status.replaceChildren(text);
        status.hidden = false;
        if (!retry) return;
        const button = document.createElement('button');
        Object.assign(button, { type: 'button', className: 'btn btn-secondary ml-3', textContent: 'Try again' });
        button.addEventListener('click', load);
        status.append(button);
    }

    async function load() {
        const current = ++turn;
        waitingItems = enteredItems();
        loaded = false;
        lines = [];
        list.replaceChildren();
        find('[data-tools]').hidden = true;
        find('[data-work-done]').hidden = true;
        find('[data-already]').hidden = true;
        refresh();
        if (!project.value) return say('Select the project to see its stock.');
        say('Loading the stock…');

        const url = new URL(form.dataset.stockUrl.replace('__PROJECT__', encodeURIComponent(project.value)), window.location.href);
        if (date.value) url.searchParams.set('date', date.value);
        if (form.dataset.entry) url.searchParams.set('except', form.dataset.entry);

        let answer;
        try {
            answer = await request(url);
        } catch (error) {
            if (current === turn) say(error.message, true);
            return undefined;
        }
        if (current !== turn) return undefined;

        const keep = new Set(waitingItems.map(keyOf));
        // What the site used lately is most likely what it used today.
        lines = answer.inventory
            .filter(stock => stock.usable_qty > 0 || keep.has(keyOf(stock)))
            .sort((a, b) => (b.last_used_on || '').localeCompare(a.last_used_on || ''))
            .map(makeLine);
        list.replaceChildren(...lines.map(line => line.node));
        loaded = true;
        waitingItems.forEach(item => fillLine(freeLine(item), item));

        const groups = [...new Set(lines.map(line => line.stock.material_group).filter(Boolean))].sort();
        const chosen = group.value;
        group.replaceChildren(new Option('All categories', ''), ...groups.map(name => new Option(name, name)));
        group.value = groups.includes(chosen) ? chosen : '';
        group.hidden = groups.length < 2;
        find('[data-tools]').hidden = lines.length < 6;

        find('[data-already-list]').replaceChildren(...answer.entries.map(entry => {
            const row = document.createElement('li');
            const link = document.createElement('a');
            Object.assign(link, { href: entry.url, textContent: `#${entry.id}`, className: 'font-semibold underline' });
            row.append(link, ` ${entry.summary || 'Material'} (${entry.status})`);
            return row;
        }));
        find('[data-already]').hidden = answer.entries.length === 0;

        const byStockKey = new Map(answer.inventory.map(stock => [stock.stock_key, stock]));
        workDone = answer.work_done
            .map(row => ({ ...row, stock: byStockKey.get(row.stock_key) }))
            .filter(row => row.stock);
        find('[data-work-done-text]').textContent = `Work Done of this day says: ${workDone
            .map(row => `${row.stock.product_name} ${show(row.quantity)} ${row.stock.unit_name || ''}`.trim()).join(', ')}.`;
        find('[data-work-done]').hidden = workDone.length === 0 || waitingItems.length > 0;
        refresh();
        return undefined;
    }

    find('[data-use-work-done]').addEventListener('click', () => {
        // One work for all of it is chosen once for the entry, unless the engineer chose another already.
        const same = !work.division.value && !work.activity.value && !enteredItems().length
            && new Set(workDone.map(row => `${row.activity_division_id}:${row.activity_id}`)).size === 1;
        if (same) setWork(workDone[0].activity_division_id, workDone[0].activity_id);
        workDone.forEach(row => fillLine(freeLine(row.stock), {
            quantity_consumed: row.quantity,
            activity_division_id: same ? '' : row.activity_division_id,
            activity_id: same ? '' : row.activity_id,
        }));
        find('[data-work-done]').hidden = true;
        refresh();
    });

    project.addEventListener('change', () => {
        if (project.value === currentProject) return;
        // The entered quantities belong to the stock of the other project.
        if (enteredItems().length && !window.confirm('Change the project? The quantities you entered will be cleared.')) {
            project.value = currentProject;
            project.dispatchEvent(new Event('change'));
            return;
        }
        currentProject = project.value;
        waitingItems = [];
        loaded = false;
        load();
    });
    date.addEventListener('change', load);
    search.addEventListener('input', refresh);
    search.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); });
    group.addEventListener('change', refresh);
    find('[data-show-all]').addEventListener('click', () => { showAll = true; refresh(); });
    Object.values(work).forEach(select => select.addEventListener('change', writeInputs));

    form.addEventListener('submit', event => {
        const stop = (text, field) => {
            event.preventDefault();
            const problem = find('[data-form-problem]');
            problem.textContent = text;
            problem.hidden = false;
            (field || problem).scrollIntoView({ behavior: 'smooth', block: 'center' });
            field?.focus({ preventScroll: true });
        };

        if (!loaded) return stop('Wait until the stock of the site is shown.');
        const entered = lines.filter(isEntered);
        if (!entered.length) return stop('Enter the used quantity of at least one material.', lines[0]?.fields.quantity_consumed);

        const wrong = entered.find(line => read(line).problem);
        if (wrong) {
            wrong.node.querySelector('details').open = true;
            return stop(read(wrong).problem, read(wrong).field);
        }
        const over = event.submitter?.name === 'submit_now' && entered.find(line => read(line).over);
        if (over) return stop('More was used than is in stock. Save it as a draft, or correct the quantity.', over.fields.quantity_consumed);
        return undefined;
    });

    // The work that most lines share is shown once, for the entry; only the others show their own.
    const workOf = item => `${item.activity_division_id || ''}:${item.activity_id || ''}`;
    const counts = new Map();
    waitingItems.forEach(item => counts.set(workOf(item), (counts.get(workOf(item)) || 0) + 1));
    const [common] = [...counts].sort((a, b) => b[1] - a[1])[0] || [':'];
    const shared = counts.has(':') ? null : waitingItems.find(item => workOf(item) === common);
    setWork(shared?.activity_division_id, shared?.activity_id);
    if (shared) {
        waitingItems = waitingItems.map(item => (workOf(item) === common ? { ...item, activity_division_id: '', activity_id: '' } : item));
    }
    load();
}
