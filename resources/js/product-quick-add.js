import { categoryPicker, request, suggestBrands } from './product-api';

const TITLES = {
    product: 'Add a new product',
    variant: 'Add a size or sub item',
    grade: 'Add a grade',
    brand: 'Add a brand',
    specification: 'Add a specification',
};

/**
 * The "add new" window of an entry form.
 *
 * open(mode, { product, variantId, projectId, name, category, subItem, onSaved, onUseExisting })
 */
export default function productQuickAdd() {
    const dialog = document.getElementById('quick-add');
    if (!dialog) return null;

    const field = name => dialog.querySelector(`[name="${name}"]`);
    const find = selector => dialog.querySelector(selector);
    const save = find('[data-save]');
    const errorText = find('[data-error]');
    const similar = find('[data-similar]');
    const showError = message => {
        errorText.textContent = message;
        errorText.hidden = !message;
    };
    const category = categoryPicker(find('[data-quick-category]'), dialog.dataset.catalogueUrl, error => showError(error.message));
    let mode = 'product';
    let context = {};
    let similarTimer = null;
    let similarTurn = 0;

    function open(newMode, newContext) {
        mode = newMode;
        context = newContext;

        find('#quick-add-title').textContent = TITLES[mode];
        find('[data-for-product]').textContent = mode === 'product' ? '' : `For ${context.product.name}`;
        dialog.querySelectorAll('input, select').forEach(input => { input.value = ''; });
        dialog.querySelectorAll('[data-show]').forEach(part => { part.hidden = !part.dataset.show.split(' ').includes(mode); });
        showError('');
        similar.hidden = true;

        if (mode === 'product') {
            field('product_name').value = context.name || '';
            category.set(context.category || {});
            findSimilar();
        }

        if (mode === 'variant') field('sub_item').value = context.subItem || '';

        dialog.showModal();
        const first = { product: 'product_name', variant: 'size' }[mode] || mode;
        field(first).focus();
    }

    /** Show existing products with a similar name, so the same one is not added twice. */
    async function findSimilar() {
        const name = field('product_name').value.trim();
        const turn = ++similarTurn;
        if (name.length < 3) {
            similar.hidden = true;
            return;
        }

        const url = new URL(dialog.dataset.searchUrl, window.location.href);
        Object.entries({ q: name, catalogue_only: 1, page: 1, per_page: 5 }).forEach(([key, value]) => url.searchParams.set(key, value));

        try {
            const { data } = await request(url);
            if (turn !== similarTurn) return;
            find('[data-similar-list]').replaceChildren(...data.map(product => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'rounded-full border border-amber-300 bg-white px-3 py-1.5 text-sm text-gray-800 hover:bg-amber-100';
                button.textContent = product.name;
                button.addEventListener('click', () => {
                    dialog.close();
                    context.onUseExisting?.(product);
                });
                return button;
            }));
            similar.hidden = data.length === 0;
        } catch {
            similar.hidden = true;
        }
    }

    function missing() {
        if (mode === 'product') {
            if (!field('product_name').value.trim()) return ['product_name', 'Enter the product name.'];
            if (!field('unit_master_id').value) return ['unit_master_id', 'Select the unit.'];
            if (category.incomplete()) return [null, 'Select the main and sub category too, or leave the trade category empty.'];
        } else if (mode === 'variant') {
            if (!field('size').value.trim() && !field('sub_item').value.trim()) return ['size', 'Enter a size or a sub item.'];
        } else if (!field(mode).value.trim()) {
            return [mode, 'Enter a name.'];
        }
        return null;
    }

    async function submit() {
        const problem = missing();
        if (problem) {
            showError(problem[1]);
            if (problem[0]) field(problem[0]).focus();
            return;
        }

        const value = name => field(name).value.trim() || null;
        const project = { project_id: context.projectId || null };
        save.disabled = true;
        showError('');

        try {
            const answer = mode === 'product'
                ? await request(dialog.dataset.productUrl, 'POST', {
                    ...project,
                    name: value('product_name'),
                    unit_master_id: value('unit_master_id'),
                    sub_category_id: category.value().sub || null,
                    ...Object.fromEntries(['sub_item', 'size', 'grade', 'brand', 'specification'].map(name => [name, value(name)])),
                })
                : await request(dialog.dataset.optionUrl.replace('__PRODUCT__', context.product.id), 'POST', {
                    ...project,
                    type: mode,
                    material_variant_id: context.variantId || null,
                    ...(mode === 'variant' ? { sub_item: value('sub_item'), size: value('size') } : { name: value(mode) }),
                });

            dialog.close();
            context.onSaved(answer);
        } catch (error) {
            showError(error.message);
        } finally {
            save.disabled = false;
        }
    }

    save.addEventListener('click', submit);
    find('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('input')) {
            event.preventDefault();
            if (!save.disabled) submit();
        }
    });
    field('product_name').addEventListener('input', () => {
        clearTimeout(similarTimer);
        similarTimer = setTimeout(findSimilar, 300);
    });
    suggestBrands(field('brand'), dialog.dataset.brandsUrl);

    return { open };
}
