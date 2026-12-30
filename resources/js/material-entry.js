import { categoryPicker, fillSelect, request } from './product-api';
import productQuickAdd from './product-quick-add';

/*
| Adding materials to a form (Material Required, Material Received, Material Dispatch):
| choose a product by search, category or a recent entry, choose its size, grade and
| brand, and collect the items that are saved with the form.
|
| The markup is in the components material-entry and material-entry-list.
| An item with "fixed: true" came from elsewhere (a requirement, the stock of a site):
| only its quantity can be changed.
*/

const NO_SUB_ITEM_CHOSEN = '__choose__';

const EDIT_ICON = '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/>';
const REMOVE_ICON = '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 10v6M14 10v6"/>';

const same = (a, b) => String(a || '').trim().toLowerCase() === String(b || '').trim().toLowerCase();

function element(tag, className, text = '') {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text;
    return node;
}

/** What tells this item apart from others of the same product. */
function itemDetails(item) {
    return [item.variant_name, item.specification_name, item.specification_text]
        .filter((part, index, all) => part && all.findIndex(other => same(other, part)) === index);
}

/**
 * quantityKey: name of the quantity column of this form.
 * inputKeys: the columns that are sent with the form.
 */
export default function materialEntry(form, { quantityKey, inputKeys, onChange = () => {} }) {
    const byId = id => document.getElementById(id);
    const saved = JSON.parse(byId('entry-form-data').textContent);
    const quickAdd = productQuickAdd();
    const productInput = form.querySelector('input[name="entry_product_id"]');
    const selector = window.Alpine.$data(productInput.closest('[x-data]'));
    const panel = byId('selected-product');
    const categories = byId('entry-categories');
    const picker = categoryPicker(categories, form.dataset.catalogueUrl, error => say(error.message, 'error'));
    const subItem = byId('entry_sub_item');
    const select = {
        variant: byId('entry_variant'),
        grade: byId('entry_grade'),
        brand: byId('entry_brand'),
        specification: byId('entry_specification'),
    };
    const quantity = byId('entry_quantity');
    const unit = byId('entry_unit');
    const details = byId('entry_details');
    const remarks = byId('entry_remarks');
    const project = byId('project_id');
    const extras = [...panel.querySelectorAll('[data-extra]')]; // E.g. damaged quantity.

    let items = saved.items;
    let editing = null;
    let product = null; // Answer of the product details call.
    let chosenCategory = { trade: '', main: '', sub: '' }; // Narrows the search; a chosen product shows its own.
    let browsedCategory = null; // Limits sizes to the category the product was browsed from.
    let unitChosen = false;
    let turn = 0;
    let clearing = false;

    /* ------------------------------------------------------------- Messages */

    function say(text, tone = 'info') {
        const message = byId('entry-message');
        message.textContent = text;
        message.hidden = !text;
        message.className = `mt-3 text-sm ${{ error: 'font-medium text-red-700', done: 'text-green-700', info: 'text-gray-600' }[tone]}`;
    }

    function ask(field, text) {
        say(text, 'error');
        field.focus();
    }

    /* ----------------------------------------------------- Chosen product */

    /** Load a product and show its fields. "chosen" preselects its options. */
    async function chooseProduct(id, name, chosen = {}) {
        const current = ++turn;
        say('');

        clearing = true;
        selector.selectProduct({ id: Number(id), name });
        clearing = false;

        try {
            const { data } = await request(form.dataset.productUrl.replace('__PRODUCT__', encodeURIComponent(id)));
            if (current !== turn) return false;
            product = data;
        } catch (error) {
            if (current !== turn) return false;
            closeProduct();
            say(error.message, 'error');
            return false;
        }

        unitChosen = Boolean(chosen.unit_master_id);
        showProduct(chosen);
        focusNext();
        return true;
    }

    /** The category to show for the product: the user's own choice, else that of its size, else the first. */
    function categoryOf(chosen) {
        const rows = product.bible_mappings;
        const inChoice = row => String(row.trade.id) === chosenCategory.trade
            && (!chosenCategory.main || String(row.main_category.id) === chosenCategory.main)
            && (!chosenCategory.sub || String(row.sub_category.id) === chosenCategory.sub);
        return rows.find(inChoice)
            || rows.find(row => chosen.material_variant_id && String(row.material_variant_id) === String(chosen.material_variant_id))
            || rows[0];
    }

    function showProduct(chosen) {
        // The search result carries a category line; keep it in step with the details.
        const path = categoryOf(chosen);
        selector.selectedProduct = {
            id: product.id,
            name: product.name,
            unit: product.unit,
            bible_paths: path ? [{ trade_name: path.trade.name, main_name: path.main_category.name, sub_name: path.sub_category.name }] : [],
        };

        if (path) picker.show({ trade: path.trade, main: path.main_category, sub: path.sub_category });
        else picker.set();
        byId('clear-categories').hidden = true;

        byId('selected-product-name').textContent = product.name;
        byId('selected-product-waiting').hidden = !product.waiting_for_review;
        panel.hidden = false;
        byId('recent-materials').hidden = true;

        const variant = product.variants.find(row => String(row.id) === String(chosen.material_variant_id));
        fillSubItems(variant ? variant.sub_item : null);
        fillVariants(chosen);
        fillOption('grade', product.grades, chosen.material_grade_id, chosen.grade_name);
        fillOption('specification', product.specifications, chosen.material_specification_id, chosen.specification_name);

        unit.value = String(chosen.unit_master_id || unit.value || '');
        if (details) details.value = same(chosen.specification_text, chosen.specification_name) ? '' : (chosen.specification_text || '');
        remarks.value = chosen.remarks || '';
        quantity.value = chosen[quantityKey] || '';
        extras.forEach(input => { input.value = chosen[input.dataset.extra] || ''; });
        if (byId('entry-problem')) byId('entry-problem').open = extras.some(input => input.value);
        showUsefulFields();
    }

    /** Fill a dropdown; a saved choice that is no longer offered stays selectable. */
    function fillOption(type, rows, chosenId = '', chosenName = '') {
        const missing = chosenId && !rows.some(row => String(row.id) === String(chosenId));
        fillSelect(select[type], missing ? [...rows, { id: chosenId, name: chosenName || 'Saved choice' }] : rows,
            type === 'variant' ? 'Select size' : 'Any', chosenId);
    }

    function availableVariants() {
        if (!browsedCategory) return product.variants;

        // Sizes tied to another category are left out; sizes without a category fit all of them.
        const categories = new Map();
        product.bible_mappings.filter(row => row.material_variant_id).forEach(row => {
            const id = String(row.material_variant_id);
            categories.set(id, [...(categories.get(id) || []), String(row.sub_category.id)]);
        });
        return product.variants.filter(row => categories.get(String(row.id))?.includes(browsedCategory) ?? true);
    }

    function fillSubItems(chosen) {
        const names = [...new Set(availableVariants().map(row => row.sub_item))];
        subItem.replaceChildren();
        if (names.length > 1) subItem.add(new Option('Select sub item', NO_SUB_ITEM_CHOSEN));
        names.forEach(name => subItem.add(new Option(name || '(none)', name)));
        if (chosen !== null && names.includes(chosen)) subItem.value = chosen;
        byId('sub-item-field').hidden = names.length < 2 && !names[0];
    }

    function fillVariants(chosen = {}) {
        const rows = availableVariants()
            .filter(row => row.sub_item === subItem.value)
            .map(row => ({ id: row.id, name: row.size_specification || row.name }));
        const chosenId = chosen.material_variant_id || (rows.length === 1 ? rows[0].id : '');

        fillOption('variant', rows, chosenId, chosen.variant_name);
        if (subItem.value === NO_SUB_ITEM_CHOSEN && !chosenId) select.variant.options[0].text = 'Select sub item first';
        applyVariant(chosen);
    }

    /** A size can have its own unit and its own brands. */
    function applyVariant(chosen = {}) {
        const variant = product.variants.find(row => String(row.id) === select.variant.value);
        const brandId = chosen.brand_master_id ?? select.brand.value;
        const brandName = chosen.brand_name || select.brand.selectedOptions[0]?.text;
        const brands = variant?.brands.length ? variant.brands : product.brands;
        const keep = 'brand_master_id' in chosen || brands.some(row => String(row.id) === String(brandId));

        fillOption('brand', brands, keep ? brandId : '', brandName);
        if (!unitChosen) unit.value = String((variant?.unit || product.unit)?.id || '');
    }

    /** Empty dropdowns are only noise: show a small "+ Grade" button instead. */
    function showUsefulFields() {
        let empty = 0;
        Object.entries(select).forEach(([type, field]) => {
            const hasRows = type === 'variant'
                ? product.variants.length > 0 || Boolean(field.value)
                : field.options.length > 1;
            form.querySelector(`[data-option-field="${type}"]`).hidden = !hasRows;
            const addButton = form.querySelector(`[data-when-empty][data-add-option="${type}"]`);
            if (addButton) addButton.hidden = hasRows;
            if (!hasRows) empty += 1;
        });
        if (byId('empty-options')) byId('empty-options').hidden = empty === 0;
    }

    function focusNext() {
        if (!byId('sub-item-field').hidden && subItem.value === NO_SUB_ITEM_CHOSEN && !select.variant.value) subItem.focus();
        else if (product.variants.length && !select.variant.value) select.variant.focus();
        else quantity.focus();
    }

    /** Back to an empty search box. */
    function closeProduct() {
        turn += 1;
        product = null;
        editing = null;
        browsedCategory = null;
        unitChosen = false;
        panel.hidden = true;
        picker.set(chosenCategory);
        byId('clear-categories').hidden = !chosenCategory.trade;
        byId('recent-materials').hidden = saved.recent.length === 0;
        byId('editing-badge').hidden = true;
        byId('add-item').textContent = 'Add to list';
        [quantity, details, remarks, ...extras].forEach(field => { if (field) field.value = ''; });
        unit.value = '';

        clearing = true;
        selector.resetSearchState();
        selector.selectedProduct = null;
        selector.selectedId = '';
        selector.query = '';
        clearing = false;
    }

    form.addEventListener('ravion-product-selected', event => {
        if (clearing) return;
        browsedCategory = chosenCategory.sub || null;
        chooseProduct(event.detail.product.id, event.detail.product.name);
    });
    form.addEventListener('ravion-product-cleared', () => {
        if (clearing || !product) return;
        const wasEditing = editing !== null;
        const typed = selector.query;
        closeProduct();
        selector.query = typed; // Typing over the chosen name starts a new search.
        if (wasEditing) say('The item in the list was not changed.');
    });

    subItem.addEventListener('change', () => { fillVariants(); focusNext(); });
    select.variant.addEventListener('change', () => applyVariant());
    unit.addEventListener('change', () => { unitChosen = Boolean(unit.value); });

    /* --------------------------------------------------------- Categories */

    /** Narrow the search to the chosen category. The products show once it is complete. */
    function applyCategories(showResults = false) {
        const { trade, main, sub } = chosenCategory;
        const chosen = Object.entries({ trade_id: trade, main_category_id: main, sub_category_id: sub }).filter(([, id]) => id);
        byId('clear-categories').hidden = !trade;
        selector.setCategory(Object.fromEntries(chosen), showResults);
    }

    function clearCategories() {
        chosenCategory = { trade: '', main: '', sub: '' };
        picker.set();
        applyCategories();
    }

    categories.addEventListener('change', () => {
        const wasEditing = editing !== null;
        chosenCategory = picker.value();
        if (product) closeProduct();
        say(wasEditing ? 'The item in the list was not changed.' : '');
        applyCategories(Boolean(chosenCategory.sub) || selector.query.trim().length >= 2);
    });
    byId('clear-categories').addEventListener('click', clearCategories);
    form.addEventListener('ravion-category-clear', () => {
        clearCategories();
        selector.search();
    });
    picker.set();

    /* -------------------------------------------------------- Adding new */

    /** The entry as it stands, to be shown again after an option was added. */
    function currentChoice() {
        return {
            material_variant_id: select.variant.value,
            variant_name: select.variant.selectedOptions[0]?.text,
            material_grade_id: select.grade.value,
            grade_name: select.grade.selectedOptions[0]?.text,
            brand_master_id: select.brand.value,
            brand_name: select.brand.selectedOptions[0]?.text,
            material_specification_id: select.specification.value,
            specification_name: select.specification.selectedOptions[0]?.text,
            specification_text: details?.value,
            unit_master_id: unitChosen ? unit.value : '',
            [quantityKey]: quantity.value,
            ...Object.fromEntries(extras.map(input => [input.dataset.extra, input.value])),
            remarks: remarks.value,
        };
    }

    function newProduct(name = '') {
        quickAdd.open('product', {
            name,
            projectId: project.value,
            category: picker.value(),
            onUseExisting: existing => { browsedCategory = null; chooseProduct(existing.id, existing.name); },
            async onSaved(answer) {
                browsedCategory = null;
                const loaded = await chooseProduct(answer.product.id, answer.product.name, {
                    material_variant_id: answer.selected.variant,
                    material_grade_id: answer.selected.grade,
                    brand_master_id: answer.selected.brand || '',
                    material_specification_id: answer.selected.specification,
                });
                if (loaded) say(answer.message, 'done');
            },
        });
    }

    form.addEventListener('ravion-product-create', event => newProduct(event.detail.name));
    byId('new-product')?.addEventListener('click', () => newProduct(product ? '' : selector.query.trim()));

    form.querySelectorAll('[data-add-option]').forEach(button => button.addEventListener('click', () => {
        const forProduct = product;
        quickAdd.open(button.dataset.addOption, {
            product: forProduct,
            variantId: select.variant.value,
            subItem: subItem.value === NO_SUB_ITEM_CHOSEN ? '' : subItem.value,
            projectId: project.value,
            async onSaved({ option, message }) {
                const column = { variant: 'material_variant_id', grade: 'material_grade_id', brand: 'brand_master_id', specification: 'material_specification_id' }[option.type];
                const choice = { ...currentChoice(), [column]: option.id };
                const loaded = await chooseProduct(forProduct.id, forProduct.name, choice);
                if (loaded) say(message, 'done');
            },
        });
    }));

    /* --------------------------------------------------------------- List */

    function addItem() {
        if (!product) return;
        if (product.variants.length && !select.variant.value) {
            const field = subItem.value === NO_SUB_ITEM_CHOSEN ? subItem : select.variant;
            ask(field, 'Select the size. If yours is not listed, use + New.');
            return;
        }
        if (!(Number(quantity.value) > 0)) {
            ask(quantity, 'Enter the quantity.');
            return;
        }
        if (!unit.value) {
            ask(unit, 'Select the unit.');
            return;
        }

        // Damaged and rejected material is part of what was received.
        const bad = extras.filter(input => input.dataset.part !== undefined).reduce((sum, input) => sum + Number(input.value || 0), 0);
        if (bad > Number(quantity.value)) {
            ask(extras[0], 'Damaged and rejected cannot be more than what was received.');
            return;
        }

        const label = field => (field.value ? field.selectedOptions[0].text : '');
        const variant = product.variants.find(row => String(row.id) === select.variant.value);
        const item = {
            id: editing !== null ? items[editing].id : null,
            material_type_id: product.id,
            product_name: product.name,
            material_variant_id: select.variant.value,
            variant_name: variant?.name || label(select.variant),
            material_grade_id: select.grade.value,
            grade_name: label(select.grade),
            brand_master_id: select.brand.value,
            brand_name: label(select.brand),
            material_specification_id: select.specification.value,
            specification_name: label(select.specification),
            // Quotations and purchase orders print this text, so it carries the specification too.
            specification_text: details?.value.trim() || label(select.specification),
            [quantityKey]: quantity.value,
            ...Object.fromEntries(extras.map(input => [input.dataset.extra, input.value])),
            unit_master_id: unit.value,
            unit_name: label(unit),
            remarks: remarks.value.trim(),
        };

        const changed = editing !== null;
        if (changed) items[editing] = item;
        else items.push(item);

        renderItems();
        closeProduct();
        say(`${item.product_name}: ${Number(item[quantityKey])} ${item.unit_name} ${changed ? 'updated' : 'added'}.`, 'done');
        selector.focusClosed();
    }

    function iconButton(icon, label, className, onClick) {
        const button = element('button', `action-icon h-10 w-10 ${className}`);
        button.type = 'button';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.innerHTML = `<svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${icon}</svg>`;
        button.addEventListener('click', onClick);
        return button;
    }

    function renderItems() {
        byId('entry-items').replaceChildren(...items.map((item, index) => {
            const row = element('div', 'flex items-center gap-2 px-4 py-2.5 sm:gap-3 sm:px-5');
            const text = element('div', 'min-w-0 flex-1');
            const small = [...itemDetails(item), item.grade_name, item.brand_name, item.remarks].filter(Boolean).join(' · ');
            const problems = extras.filter(input => Number(item[input.dataset.extra]) > 0)
                .map(input => `${Number(item[input.dataset.extra])} ${input.dataset.word}`).join(', ');

            text.append(element('div', 'break-words text-sm font-semibold text-gray-900', item.product_name || `Product #${item.material_type_id}`));
            if (small) text.append(element('div', 'break-words text-xs text-gray-600', small));

            if (problems) text.append(element('div', 'text-xs font-semibold text-red-700', problems));
            if (item.source_label) text.append(element('div', 'text-xs font-semibold text-accent', item.source_label));

            row.append(
                element('span', 'w-5 shrink-0 text-sm tabular-nums text-gray-500', `${index + 1}.`),
                text,
                ...(item.fixed ? [quantityInput(item, index)] : [
                    element('span', 'shrink-0 text-right text-sm font-bold tabular-nums text-brand', `${Number(item[quantityKey])} ${item.unit_name || ''}`),
                    iconButton(EDIT_ICON, `Edit ${item.product_name}`, '', () => editItem(index)),
                ]),
                iconButton(REMOVE_ICON, `Remove ${item.product_name}`, 'action-icon-danger', () => removeItem(index))
            );
            return row;
        }));

        byId('item-count').textContent = `${items.length} ${items.length === 1 ? 'item' : 'items'}`;
        byId('no-items').hidden = items.length > 0;

        byId('item-inputs').replaceChildren(...items.flatMap((item, index) => inputKeys.map(key => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = `items[${index}][${key}]`;
            input.value = item[key] ?? '';
            return input;
        })));
        onChange(items);
    }

    /** An item from a requirement or from stock keeps its identity; only the quantity changes. */
    function quantityInput(item, index) {
        const label = element('label', 'flex shrink-0 items-center gap-1.5 text-sm font-semibold text-gray-700');
        const input = document.createElement('input');
        Object.assign(input, { type: 'number', inputMode: 'decimal', min: '0.001', step: '0.001', value: Number(item[quantityKey]) || '', required: true });
        input.className = 'h-10 w-24 rounded-lg border-gray-300 text-right text-sm font-semibold';
        input.setAttribute('aria-label', `Quantity of ${item.product_name}`);
        input.addEventListener('input', () => {
            item[quantityKey] = input.value;
            byId('item-inputs').querySelector(`[name="items[${index}][${quantityKey}]"]`).value = input.value;
        });
        input.addEventListener('change', () => onChange(items));
        label.append(input, element('span', '', item.unit_name || ''));
        return label;
    }

    async function editItem(index) {
        const item = items[index];
        editing = null;
        browsedCategory = null;

        if (!await chooseProduct(item.material_type_id, item.product_name, { ...item, brand_master_id: item.brand_master_id || '' })) return;

        editing = index;
        byId('editing-badge').hidden = false;
        byId('add-item').textContent = 'Update item';
        byId('material-entry').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function removeItem(index) {
        if (!window.confirm(`Remove ${items[index].product_name} from the list?`)) return;
        items.splice(index, 1);
        if (editing === index) closeProduct();
        else if (editing !== null && editing > index) editing -= 1;
        renderItems();
    }

    byId('add-item').addEventListener('click', addItem);
    byId('cancel-item').addEventListener('click', () => { closeProduct(); say(''); });
    panel.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('input')) {
            event.preventDefault();
            addItem();
        }
    });

    form.addEventListener('submit', event => {
        // A material that was filled in but not added would be lost without a word.
        const problem = product
            ? (editing !== null ? 'Tap "Update item" first, or Cancel.' : `${product.name} is not in the list yet. Tap "Add to list" first, or Cancel.`)
            : (items.length === 0 ? 'Add at least one material first.' : '');
        if (!problem) return;

        event.preventDefault();
        say(problem, 'error');
        byId('material-entry').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });

    /* ------------------------------------------------------------ Recent */

    saved.recent.forEach(item => {
        const button = element('button', 'max-w-full truncate rounded-full border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-800 hover:border-accent hover:bg-blue-50',
            [item.product_name, item.variant_name, item.grade_name, item.brand_name].filter(Boolean).join(', '));
        button.type = 'button';
        button.addEventListener('click', () => {
            browsedCategory = null;
            chooseProduct(item.material_type_id, item.product_name, { ...item, brand_master_id: item.brand_master_id || '' });
        });
        byId('recent-materials').append(button);
    });

    renderItems();
    byId('recent-materials').hidden = saved.recent.length === 0;

    return {
        items: () => items,
        /** Put items in the list that were not entered by hand. */
        add(...added) {
            items.push(...added);
            renderItems();
        },
        removeWhere(test) {
            if (!items.some(test)) return;
            if (product) closeProduct();
            items = items.filter(item => !test(item));
            renderItems();
        },
        say,
    };
}
