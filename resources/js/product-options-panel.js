import { categoryPicker, request, suggestBrands } from './product-api';

/*
| Sizes, grades, brands and specifications of one product, on its edit page and its
| approval page. Every change is saved at once, separately from the page's own form.
*/

function chip(group, option, handlers) {
    const row = document.createElement('li');
    row.className = 'flex items-center gap-1 border-b border-gray-100 px-3 py-1 text-sm last:border-0';

    const name = document.createElement('span');
    name.className = 'min-w-0 flex-1 break-words text-gray-800';
    name.textContent = option.name;
    row.append(name);

    [['Change', 'text-accent', handlers.edit], ['Remove', 'text-red-700', handlers.remove]].forEach(([label, colour, action]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `rounded px-2 py-1.5 text-xs font-semibold hover:bg-gray-100 ${colour}`;
        button.textContent = label;
        button.setAttribute('aria-label', `${label} ${option.name}`);
        button.addEventListener('click', () => action(group, option));
        row.append(button);
    });

    return row;
}

function setupPanel(panel) {
    const message = panel.querySelector('[data-panel-message]');
    const url = panel.dataset.url;
    let options = JSON.parse(panel.querySelector('[data-panel-options]').textContent);

    function say(text, failed = false) {
        message.textContent = text;
        message.className = `mt-2 min-h-5 text-sm ${failed ? 'text-red-700' : 'text-green-700'}`;
    }

    function stopEditing(group) {
        delete group.dataset.editing;
        group.querySelectorAll('input').forEach(input => { input.value = ''; });
        group.querySelector('[data-save]').textContent = 'Add';
        group.querySelector('[data-cancel]').hidden = true;
    }

    const handlers = {
        edit(group, option) {
            group.dataset.editing = option.id;
            group.querySelectorAll('input').forEach(input => { input.value = option[input.name] ?? ''; });
            group.querySelector('[data-save]').textContent = 'Save';
            group.querySelector('[data-cancel]').hidden = false;
            group.querySelector('input').focus();
        },
        async remove(group, option) {
            if (!window.confirm(`Remove "${option.name}" from this product? Entries already saved keep it.`)) return;
            await send(group, `${url}/${group.dataset.type}/${option.id}`, 'DELETE');
        },
    };

    function render() {
        panel.querySelectorAll('[data-type]').forEach(group => {
            const rows = options[group.dataset.type] || [];
            group.querySelector('[data-count]').textContent = rows.length;
            group.querySelector('[data-list]').replaceChildren(...rows.map(option => chip(group, option, handlers)));
            group.querySelector('[data-empty]').hidden = rows.length > 0;
        });
    }

    async function send(group, address, method, body = null) {
        const save = group.querySelector('[data-save]');
        save.disabled = true;
        try {
            const answer = await request(address, method, body);
            options = answer.options;
            render();
            stopEditing(group);
            say(answer.message);
        } catch (error) {
            say(error.message, true);
        } finally {
            save.disabled = false;
        }
    }

    panel.querySelectorAll('[data-type]').forEach(group => {
        const type = group.dataset.type;
        const inputs = Array.from(group.querySelectorAll('input'));

        const save = async () => {
            const values = Object.fromEntries(inputs.map(input => [input.name, input.value.trim()]));
            if (!Object.values(values).some(Boolean)) {
                inputs[0].focus();
                return;
            }
            const editing = group.dataset.editing;
            await (editing
                ? send(group, `${url}/${type}/${editing}`, 'PATCH', values)
                : send(group, url, 'POST', { type, ...values }));
            inputs[0].focus();
        };

        group.querySelector('[data-save]').addEventListener('click', save);
        group.querySelector('[data-cancel]').addEventListener('click', () => stopEditing(group));
        inputs.forEach(input => input.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            save();
        }));

        if (type === 'brand') suggestBrands(inputs[0], panel.dataset.brandsUrl);
    });

    render();
}

export default function setupProductPages() {
    document.querySelectorAll('[data-product-options]').forEach(setupPanel);

    document.querySelectorAll('[data-category-picker]').forEach(root => {
        categoryPicker(root, root.dataset.categoryPicker).set({
            trade: root.dataset.trade,
            main: root.dataset.main,
            sub: root.dataset.sub,
        });
    });

    document.querySelectorAll('[data-brand-names]').forEach(input => suggestBrands(input, input.dataset.brandNames));
}
