import materialEntry from './material-entry';
import siteFields from './site-fields';

/*
| Material Received form. Material that was expected (order, dispatch, requirement) shows
| its lines, to be ticked off with a quantity. Direct material is added to a list.
*/

const number = input => Number(input?.value || 0);

function setupLines(form) {
    const lines = [...form.querySelectorAll('[data-line]')];

    const parts = line => ({
        received: line.querySelector('[data-received]'),
        damaged: line.querySelector('[data-quantity="damaged"]'),
        rejected: line.querySelector('[data-quantity="rejected"]'),
        short: line.querySelector('[data-quantity="short"]'),
        problem: line.querySelector('details'),
        result: line.querySelector('[data-result]'),
    });

    /** What the quantities of a line mean, or what is wrong with them. */
    function read(line) {
        const { received, damaged, rejected, short } = parts(line);
        const [got, bad, missing, expected] = [number(received), number(damaged) + number(rejected), number(short), Number(line.dataset.expected)];
        const unit = line.dataset.unit;
        const show = value => `${Number(value.toFixed(3))} ${unit}`;

        if (bad > got + 0.0005) return { problem: 'Damaged and rejected are part of what was received, so they cannot be more than it.' };
        if (line.dataset.limited !== undefined && got + missing > expected + 0.0005) {
            return { problem: `Only ${show(expected)} is pending. Enter anything extra as a separate direct receipt.` };
        }
        const extra = line.dataset.ordered !== undefined && got + missing > expected + 0.0005 ? got + missing - expected : 0;
        if (extra && missing) return { problem: `Only ${show(expected)} is pending, so it cannot be short as well.` };
        if (got + missing === 0) return { text: '' };

        const left = Math.max(0, expected - got - missing);
        return {
            entered: true,
            extra,
            text: [
                extra ? `${show(extra)} more than ordered, marked for PMO` : '',
                bad > 0 ? `${show(got - bad)} goes into stock` : '',
                missing > 0 ? `${show(missing)} short, will not be expected any more` : '',
                left > 0.0005 ? `${show(left)} still to come` : '',
            ].filter(Boolean).join(' · '),
        };
    }

    function refresh() {
        const entered = lines.filter(line => {
            const { problem, text, extra, entered: hasQuantity } = read(line);
            const { result } = parts(line);
            result.textContent = problem || text;
            result.className = `mt-2 text-sm ${problem ? 'font-semibold text-red-700' : extra ? 'font-semibold text-amber-800' : 'text-gray-600'}`;
            result.hidden = !result.textContent;
            line.toggleAttribute('data-entered', Boolean(hasQuantity));
            return hasQuantity;
        });
        form.querySelector('[data-line-count]').textContent = `${entered.length} of ${lines.length}`;
    }

    function fill(line) {
        const { received, short } = parts(line);
        received.value = Number(Math.max(0, Number(line.dataset.expected) - number(short)).toFixed(3));
    }

    lines.forEach(line => {
        line.addEventListener('input', refresh);
        line.querySelector('[data-fill]').addEventListener('click', () => { fill(line); refresh(); });
        const { problem, damaged, rejected, short } = parts(line);
        problem.open = [damaged, rejected, short].some(input => number(input) > 0);
    });
    form.querySelector('[data-fill-all]').addEventListener('click', () => {
        lines.forEach(line => { if (!number(parts(line).received)) fill(line); });
        refresh();
    });

    form.addEventListener('submit', event => {
        const wrong = lines.find(line => read(line).problem);
        const nothing = !lines.some(line => read(line).entered);
        if (!wrong && !nothing) return;

        event.preventDefault();
        const line = wrong || lines[0];
        if (nothing) {
            const { result } = parts(line);
            result.textContent = 'Enter what arrived for at least one material.';
            result.className = 'mt-2 text-sm font-semibold text-red-700';
            result.hidden = false;
        }
        line.scrollIntoView({ behavior: 'smooth', block: 'center' });
        parts(line).received.focus({ preventScroll: true });
    });

    refresh();
    return () => lines.map((line, index) => ({ index, name: line.dataset.name }));
}

/** Tap a kind of photo, take it, see it. Each one is its own file field. */
function setupPhotos(form, materials) {
    const list = form.querySelector('[data-photo-list]');
    const template = form.querySelector('[data-photo-template]');
    let next = 0;

    function fillMaterials(select) {
        const chosen = select.value;
        const rows = materials();
        select.replaceChildren(new Option('Whole delivery', ''), ...rows.map(({ index, name }) => new Option(name, index)));
        select.value = rows.some(({ index }) => String(index) === chosen) ? chosen : '';
        select.hidden = rows.length < 2;
    }

    form.querySelectorAll('[data-add-photo]').forEach(button => button.addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        const file = row.querySelector('input[type="file"]');
        const index = next++;
        row.querySelectorAll('[data-name]').forEach(field => { field.name = `photos[${index}][${field.dataset.name}]`; });
        row.querySelector('[data-name="photo_type"]').value = button.dataset.addPhoto;
        row.querySelector('[data-photo-label]').textContent = button.dataset.addPhoto;
        row.hidden = true;
        list.append(row);

        file.addEventListener('change', () => {
            if (!file.files.length) return;
            const image = row.querySelector('img');
            URL.revokeObjectURL(image.src);
            image.src = URL.createObjectURL(file.files[0]);
            row.hidden = false;
            fillMaterials(row.querySelector('select'));
        });
        // Nothing was taken: leave no empty row behind.
        file.addEventListener('cancel', () => { if (!file.files.length) row.remove(); });
        row.querySelector('[data-remove-photo]').addEventListener('click', () => row.remove());
        file.click();
    }));

    form.querySelectorAll('[data-saved-photo]').forEach(photo => {
        photo.querySelector('input').addEventListener('change', event => photo.classList.toggle('opacity-40', event.target.checked));
    });

    form.addEventListener('submit', () => {
        list.querySelectorAll('input[type="file"]').forEach(file => {
            if (!file.files.length) file.closest('[data-photo]').remove();
        });
    });

    return () => list.querySelectorAll('select').forEach(fillMaterials);
}

export default function setupMaterialReceivedForm() {
    const form = document.getElementById('material-received-form');
    if (!form) return;

    siteFields(form);

    if (form.querySelector('[data-line]')) {
        setupPhotos(form, setupLines(form));
        return;
    }

    let refreshPhotos = () => {};
    const entry = materialEntry(form, {
        quantityKey: 'quantity_received',
        inputKeys: [
            'id', 'material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id',
            'unit_master_id', 'quantity_received', 'short_quantity', 'damaged_quantity', 'rejected_quantity', 'remarks',
        ],
        onChange: () => refreshPhotos(),
    });
    refreshPhotos = setupPhotos(form, () => entry.items().map((item, index) => ({ index, name: item.product_name })));
}
