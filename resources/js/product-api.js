/* Shared by the product entry screens: server calls, dropdowns and brand suggestions. */

const token = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

/** Resolves to the JSON answer, or throws an Error with a message fit to show. */
export async function request(url, method = 'GET', body = null) {
    let response;

    try {
        response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(method === 'GET' ? {} : { 'X-CSRF-TOKEN': token() }),
                ...(body ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body ? JSON.stringify(body) : undefined,
        });
    } catch {
        throw new Error('No connection to the server. Try again when you have signal.');
    }

    const payload = await response.json().catch(() => ({}));
    if (response.ok) return payload;

    const messages = {
        401: 'Your login has expired. Log in again.',
        403: 'You do not have permission to do this.',
        419: 'This page was open too long. Save what you can, refresh it and try again.',
    };
    const firstError = Object.values(payload.errors || {})[0]?.[0];

    throw new Error(firstError || messages[response.status] || (response.status < 500 && payload.message) || 'Something went wrong. Please try again.');
}

/** One level of Trade > Main > Sub Category > Product. */
export async function catalogue(baseUrl, level, params = {}) {
    const url = new URL(baseUrl, window.location.href);
    url.searchParams.set('level', level);
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));

    return (await request(url)).data || [];
}

export function fillSelect(select, rows, placeholder, selected = '') {
    select.replaceChildren(new Option(placeholder, ''));
    rows.forEach(row => select.add(new Option(row.name, row.id)));
    select.value = String(selected || '');
    if (select.selectedIndex < 0) select.value = '';
}

/**
 * Three linked dropdowns marked data-category="trade|main|sub".
 * set() fills them from another picker or an existing path.
 */
export function categoryPicker(root, url, onError = () => {}) {
    const [trade, main, sub] = ['trade', 'main', 'sub'].map(level => root.querySelector(`[data-category="${level}"]`));
    let turn = 0;

    async function load(select, level, params, placeholder, selected) {
        const current = turn;
        const rows = await catalogue(url, level, params);
        if (current === turn) fillSelect(select, rows, placeholder, selected);
    }

    function clearBelow(level) {
        if (level < 2) fillSelect(main, [], 'Select trade first');
        fillSelect(sub, [], 'Select main category first');
        main.disabled = !trade.value;
        sub.disabled = !main.value;
    }

    async function set(path = {}) {
        turn += 1;
        // Drop what no longer applies at once, so that value() is right while the lists load.
        if (!path.trade) trade.value = '';
        if (!path.main) clearBelow(1);
        else if (!path.sub) clearBelow(2);

        try {
            await load(trade, 'trades', {}, 'Select trade category', path.trade);
            clearBelow(1);
            if (!trade.value) return;
            await load(main, 'main_categories', { trade_id: trade.value }, 'Select main category', path.main);
            clearBelow(2);
            if (!main.value) return;
            await load(sub, 'sub_categories', { main_category_id: main.value }, 'Select sub category', path.sub);
        } catch (error) {
            onError(error);
        }
    }

    /** Show a known path at once, e.g. of a chosen product, then load the other choices of each level. */
    async function show(path) {
        turn += 1;
        [[trade, path.trade], [main, path.main], [sub, path.sub]].forEach(([select, row]) => {
            if (![...select.options].some(option => option.value === String(row.id))) select.add(new Option(row.name, row.id));
            select.value = String(row.id);
            select.disabled = false;
        });
        try {
            await Promise.all([
                load(trade, 'trades', {}, 'Select trade category', path.trade.id),
                load(main, 'main_categories', { trade_id: path.trade.id }, 'Select main category', path.main.id),
                load(sub, 'sub_categories', { main_category_id: path.main.id }, 'Select sub category', path.sub.id),
            ]);
        } catch (error) {
            onError(error);
        }
    }

    trade.addEventListener('change', () => set({ trade: trade.value }));
    main.addEventListener('change', () => set({ trade: trade.value, main: main.value }));

    return {
        set,
        show,
        value: () => ({ trade: trade.value, main: main.value, sub: sub.value }),
        /** A category was started but not finished. */
        incomplete: () => Boolean(trade.value) && !sub.value,
    };
}

/** Suggest existing brand names while typing, so one brand does not get two spellings. */
export function suggestBrands(input, url) {
    const list = document.createElement('datalist');
    list.id = `brand-names-${Math.random().toString(36).slice(2, 8)}`;
    input.after(list);
    input.setAttribute('list', list.id);
    input.autocomplete = 'off';

    let timer = null;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const address = new URL(url, window.location.href);
            address.searchParams.set('q', input.value.trim());
            try {
                const { data } = await request(address);
                list.replaceChildren(...data.map(name => new Option(name, name)));
            } catch {
                // Typing the brand still works without suggestions.
            }
        }, 200);
    });
}
