/*
| Work Done form: the labour of each activity, chosen by name from the attendance of the
| day, and saving in the background so that a problem never clears what was entered.
| Materials, machinery and activity cards are in public/js/ravion-*.js.
*/

const SEARCH_FROM = 9; // A shorter list needs no search box.

export default function setupWorkDoneForm() {
    const form = document.querySelector('[data-ref-work-done-form]');
    if (!form) return;

    const project = form.querySelector('[data-ref-project-field]');
    const date = form.querySelector('[data-ref-work-date-field]');
    const cards = form.querySelector('[data-ref-activity-container]');
    const rowTemplate = form.querySelector('[data-labour-row]');
    const groupTemplate = form.querySelector('[data-labour-group]');
    const overview = form.querySelector('[data-labour-overview]');

    let people = []; // Who is present: { id, name, code, type, contractor, note, saved_work }
    let attendance = 'none';
    let loaded = false;
    let problem = '';
    let turn = 0;

    const chosenBy = new Map(); // panel => Map of labour id => name
    const panels = () => [...form.querySelectorAll('[data-labour-panel]')];
    const cardOf = panel => panel.closest('[data-ref-activity-card]');
    const numberOf = panel => [...cards.querySelectorAll('[data-ref-activity-card]')].indexOf(cardOf(panel));
    const chosen = panel => {
        if (!chosenBy.has(panel)) chosenBy.set(panel, new Map(JSON.parse(panel.dataset.chosen || '[]').map(({ id, name }) => [id, name])));
        return chosenBy.get(panel);
    };

    /* ------------------------------------------------------------ Labour */

    function makeRow(panel, person, present = true) {
        const row = rowTemplate.content.firstElementChild.cloneNode(true);
        const box = row.querySelector('input');
        box.name = `works[${numberOf(panel)}][labour_ids][${person.id}]`;
        box.value = person.id;
        box.checked = chosen(panel).has(person.id);
        row.dataset.person = person.id;
        row.dataset.search = [person.name, person.code, person.type, person.contractor].filter(Boolean).join(' ').toLowerCase();
        row.querySelector('[data-name]').textContent = person.name;
        row.querySelector('[data-details]').textContent = present
            ? [person.code, person.contractor, person.note].filter(Boolean).join(' · ')
            : '';
        if (!present && loaded) row.querySelector('[data-also]').textContent = 'Not marked present on this date. Untick, or correct the attendance.';
        box.addEventListener('change', () => {
            if (box.checked) chosen(panel).set(person.id, person.name);
            else chosen(panel).delete(person.id);
            refresh();
        });
        return row;
    }

    function makeGroup(panel, title, members, present) {
        const group = groupTemplate.content.firstElementChild.cloneNode(true);
        const all = group.querySelector('[data-all]');
        group.querySelector('[data-title]').textContent = title;
        group.querySelector('[data-rows]').append(...members.map(person => makeRow(panel, person, present)));
        all.hidden = members.length < 2;
        all.addEventListener('click', () => {
            const boxes = shownBoxes(group);
            const tick = boxes.some(box => !box.checked);
            boxes.filter(box => box.checked !== tick).forEach(box => {
                box.checked = tick;
                box.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
        return group;
    }

    const shownBoxes = group => [...group.querySelectorAll('[data-person]:not([hidden]) input')];

    function draw(panel) {
        const ids = new Set(people.map(person => person.id));
        const missing = [...chosen(panel)].filter(([id]) => !ids.has(id)).map(([id, name]) => ({ id, name }));
        const types = [...new Set(people.map(person => person.type))];

        panel.querySelector('[data-list]').replaceChildren(
            ...(missing.length ? [makeGroup(panel, loaded ? 'Not in the attendance' : 'Chosen before', missing, false)] : []),
            ...types.map(type => {
                const members = people.filter(person => person.type === type);
                return makeGroup(panel, `${type} (${members.length})`, members, true);
            }),
        );
        const search = panel.querySelector('[data-search]');
        search.hidden = people.length < SEARCH_FROM;
        if (search.hidden) search.value = '';
        filter(panel);

        panel.querySelector('[data-status]').textContent = problem || statusText();
        const incomplete = Boolean(project.value && date.value) && (Boolean(problem) || !people.length || attendance === 'waiting');
        panel.querySelector('[data-again]').hidden = !incomplete;
        const mark = panel.querySelector('[data-mark]');
        if (mark) mark.hidden = !loaded || people.length > 0;
    }

    function statusText() {
        if (!project.value || !date.value) return 'Select a project and date to see who is present.';
        if (!loaded) return 'Loading who is present…';
        if (attendance === 'none') return 'Attendance is not marked for this site and date yet. Mark it and tap Check again, or save now and add the labour later.';
        if (attendance === 'rejected') return 'The attendance of this date was rejected. Correct it and tap Check again, or save now and add the labour later.';
        if (!people.length) return 'Nobody is marked present at this site on this date.';
        return `${people.length} present.${attendance === 'waiting' ? ' The attendance is not approved yet, so this list can still change.' : ''}`;
    }

    function filter(panel) {
        const words = panel.querySelector('[data-search]').value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        panel.querySelectorAll('[data-person]').forEach(row => {
            row.hidden = !words.every(word => row.dataset.search.includes(word));
        });
        panel.querySelectorAll('[data-list] > *').forEach(group => {
            const boxes = shownBoxes(group);
            group.hidden = !boxes.length;
            group.querySelector('[data-all]').textContent = boxes.length && boxes.every(box => box.checked) ? 'Untick all' : 'Tick all';
        });
    }

    const workName = panel => {
        const operation = cardOf(panel).querySelector('[data-bible-operation]');
        return `Work ${numberOf(panel) + 1}${operation?.value ? ` (${operation.selectedOptions[0].text})` : ''}`;
    };

    /** Counts, "also on" notes and who is not on any work yet. */
    function refresh() {
        const all = panels();
        [...chosenBy.keys()].filter(panel => !panel.isConnected).forEach(panel => chosenBy.delete(panel));
        const names = new Map(all.map(panel => [panel, workName(panel)]));

        all.forEach(panel => {
            panel.querySelector('[data-count]').textContent = `${chosen(panel).size} chosen`;
            panel.querySelector('[data-names]').textContent = [...chosen(panel).values()].join(', ');
            people.forEach(person => {
                const elsewhere = [
                    ...all.filter(other => other !== panel && chosen(other).has(person.id)).map(other => names.get(other)),
                    ...person.saved_work,
                ];
                const note = panel.querySelector(`[data-person="${person.id}"] [data-also]`);
                if (note) note.textContent = elsewhere.length ? `Also on ${elsewhere.join(', ')}` : '';
            });
            filter(panel);
        });

        const placed = new Set(all.flatMap(panel => [...chosen(panel).keys()]));
        const total = form.querySelector('[data-ref-summary="labour"]');
        if (total) total.textContent = placed.size;

        const free = people.filter(person => !placed.has(person.id) && !person.saved_work.length);
        overview.hidden = !people.length;
        overview.textContent = free.length
            ? `${people.length - free.length} of ${people.length} present labour are on a work. Not on any work yet: ${free.map(person => person.name).join(', ')}.`
            : `All ${people.length} present labour are on a work.`;
    }

    function drawAll() {
        panels().forEach(draw);
        refresh();
    }

    /** With another project or date, only labour who are present there stay chosen. */
    async function load(moved = false) {
        const current = ++turn;
        people = [];
        loaded = false;
        problem = '';
        if (moved) panels().forEach(panel => chosen(panel).clear());
        drawAll();
        if (!project.value || !date.value) return;

        const url = new URL(form.dataset.labourUrl, window.location.origin);
        url.searchParams.set('project_id', project.value);
        url.searchParams.set('work_date', date.value);
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error();
            const answer = await response.json();
            if (current !== turn) return;
            people = answer.data;
            attendance = answer.attendance;
            loaded = true;
        } catch {
            if (current !== turn) return;
            problem = 'Could not load who is present. Check the connection and tap Check again.';
        }
        drawAll();
    }

    form.addEventListener('input', event => {
        if (event.target.matches('[data-labour-panel] [data-search]')) filter(event.target.closest('[data-labour-panel]'));
    });
    form.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('[data-labour-panel] [data-search]')) event.preventDefault();
    });
    form.addEventListener('click', event => {
        if (event.target.closest('[data-labour-panel] [data-again]')) load();
    });
    form.addEventListener('change', event => {
        if (event.target === project || event.target === date) load(true);
        else if (event.target.matches('[data-bible-picker] select')) refresh();
    });
    new MutationObserver(() => {
        panels().filter(panel => !chosenBy.has(panel)).forEach(draw);
        refresh();
    }).observe(cards, { childList: true });

    /* ------------------------------------------------------------ Saving */

    const problems = form.querySelector('[data-form-problems]');
    let sending = false;
    let loginExpired = false;

    /** After a new login in another tab, this page needs the new security token. */
    async function renewToken() {
        const session = await fetch('/app/session', { headers: { Accept: 'application/json' }, cache: 'no-store' }).then(response => response.json());
        form.querySelector('input[name="_token"]').value = session.token;
    }

    function openCard(card) {
        const body = card?.querySelector('[data-ref-activity-body]');
        if (!body?.classList.contains('hidden')) return;
        card.querySelector('[data-ref-toggle-activity]')?.click();
    }

    function showProblems(messages) {
        problems.querySelector('ul').replaceChildren(...[...new Set(messages)].map(message => {
            const item = document.createElement('li');
            item.textContent = message;
            return item;
        }));
        problems.hidden = false;
        problems.scrollIntoView({ block: 'center' });
        problems.focus({ preventScroll: true });
    }

    /** Laravel's errors, with the number of the activity they belong to. */
    function errorLines(errors) {
        return Object.entries(errors).flatMap(([field, messages]) => {
            const index = field.match(/^works\.(\d+)\./)?.[1];
            if (index !== undefined) openCard(cards.querySelectorAll('[data-ref-activity-card]')[index]);
            return messages.map(message => (index === undefined ? message : `Work ${Number(index) + 1}: ${message}`));
        });
    }

    // The browser cannot point at an empty required field inside a closed activity.
    form.addEventListener('invalid', event => openCard(event.target.closest('[data-ref-activity-card]')), true);

    form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return; // Stopped by the material check.
        event.preventDefault();
        if (sending) return;

        sending = true;
        problems.hidden = true;
        const button = form.querySelector('button[type="submit"]');
        const label = button.textContent;
        button.disabled = true;
        button.textContent = 'Saving…';

        try {
            if (loginExpired) await renewToken();
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
            const answer = await response.json().catch(() => ({}));

            if (response.ok && answer.redirect) {
                form.ravionMarkSent?.(); // The next page confirms the save, and the phone drops its copy.
                window.location.assign(answer.redirect);
                return;
            }
            loginExpired = response.status === 401 || response.status === 419;
            if (response.status === 422 && answer.errors) {
                showProblems(errorLines(answer.errors));
                // The attendance changed while the form was open.
                if (Object.keys(answer.errors).some(field => field.endsWith('.labour_ids'))) load();
            }
            else if (loginExpired) showProblems(['Your login has expired. Log in again in another tab, then tap Save here.']);
            else if (response.status === 413) showProblems(['The photos are too large to send together. Remove some and add them later.']);
            else showProblems([(response.status < 500 && answer.message) || 'The server could not save this. Please try again.']);
        } catch {
            form.ravionKeepDraft?.(Date.now());
            showProblems(['The connection was lost while saving. Check the Work Done list before you save again, so that it is not entered twice.']);
        }

        ready(button, label);
    });

    function ready(button, label) {
        sending = false;
        button.disabled = false;
        button.textContent = label;
    }

    load();
}
