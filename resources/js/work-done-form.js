/*
| Work Done form: the labour of each activity, chosen by name from the attendance of the
| day, and saving in the background so that a problem never clears what was entered.
| Materials, machinery and activity cards are in public/js/ravion-*.js.
*/

const SEARCH_FROM = 9; // A shorter list needs no search box.
const OPEN_UP_TO = 24; // With more labour than this, each trade starts closed.
const NAMES_SHOWN = 8;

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

    const rowsOf = new Map(); // panel => [{ person, node, box, also, group, words, elsewhere }]
    const part = (panel, name) => panel.querySelector(`[data-${name}]`);

    function choose(panel, rows, tick) {
        rows.forEach(({ person, box }) => {
            box.checked = tick;
            if (tick) chosen(panel).set(person.id, person.name);
            else chosen(panel).delete(person.id);
        });
        refresh();
        // The phone keeps a copy of the entry after each change.
        part(panel, 'ids').dispatchEvent(new Event('input', { bubbles: true }));
    }

    function open(panel, wanted) {
        part(panel, 'box').hidden = !wanted;
        part(panel, 'select').setAttribute('aria-expanded', String(wanted));
        part(panel, 'chevron').classList.toggle('rotate-180', wanted);
        if (!wanted) part(panel, 'select').scrollIntoView({ block: 'nearest' });
    }

    function makeRow(panel, group, person, present) {
        const node = rowTemplate.content.firstElementChild.cloneNode(true);
        const box = node.querySelector('input');
        node.dataset.person = person.id;
        box.checked = chosen(panel).has(person.id);
        part(node, 'name').textContent = person.name;
        part(node, 'details').textContent = present ? [person.code, person.contractor, person.note].filter(Boolean).join(' · ') : '';
        if (!present && loaded) part(node, 'also').textContent = 'Not marked present on this date. Untick, or correct the attendance.';
        const row = {
            person, node, box, group, present,
            also: part(node, 'also'),
            words: [person.name, person.code, person.type, person.contractor].filter(Boolean).join(' ').toLowerCase(),
            elsewhere: [],
        };
        box.addEventListener('change', () => choose(panel, [row], box.checked));
        return row;
    }

    function makeGroup(panel, title, members, present) {
        const node = groupTemplate.content.firstElementChild.cloneNode(true);
        const group = { node, title, open: !present || people.length <= OPEN_UP_TO, rows: [] };
        group.rows = members.map(person => makeRow(panel, group, person, present));
        part(node, 'rows').append(...group.rows.map(row => row.node));
        part(node, 'open').addEventListener('click', () => {
            group.open = !group.open;
            filter(panel);
        });
        part(node, 'all').addEventListener('click', () => {
            const rows = group.rows.filter(row => row.matches);
            choose(panel, rows, rows.some(row => !row.box.checked));
        });
        return group;
    }

    function draw(panel) {
        const ids = new Set(people.map(person => person.id));
        const missing = [...chosen(panel)].filter(([id]) => !ids.has(id)).map(([id, name]) => ({ id, name }));
        const types = [...new Set(people.map(person => person.type))];
        const groups = [
            ...(missing.length ? [makeGroup(panel, loaded ? 'Not in the attendance' : 'Chosen before', missing, false)] : []),
            ...types.map(type => makeGroup(panel, type, people.filter(person => person.type === type), true)),
        ];
        rowsOf.set(panel, groups.flatMap(group => group.rows));
        part(panel, 'list').replaceChildren(...groups.map(group => group.node));

        const tools = part(panel, 'tools');
        tools.hidden = people.length < SEARCH_FROM;
        if (tools.hidden) part(panel, 'search').value = '';
        fillTeams(part(panel, 'team'), types);

        part(panel, 'select').hidden = !people.length && !missing.length;
        part(panel, 'present').textContent = people.length ? `${people.length} present` : '';
        // Someone who is no longer present has to be unticked, so show them.
        if (loaded && missing.length) open(panel, true);
        else if (part(panel, 'select').hidden) part(panel, 'box').hidden = true;

        part(panel, 'status').textContent = problem || statusText();
        const incomplete = Boolean(project.value && date.value) && (Boolean(problem) || !people.length || attendance === 'waiting');
        part(panel, 'again').hidden = !incomplete;
        const mark = part(panel, 'mark');
        if (mark) mark.hidden = !loaded || people.length > 0;
    }

    function fillTeams(select, types) {
        const before = select.value;
        const options = (label, kind, names) => {
            const group = document.createElement('optgroup');
            group.label = label;
            group.append(...names.map(name => new Option(`${name} (${people.filter(person => person[kind] === name).length})`, `${kind}:${name}`)));
            return names.length ? [group] : [];
        };
        const contractors = [...new Set(people.map(person => person.contractor).filter(Boolean))].sort();
        select.replaceChildren(new Option('All teams', ''), ...options('Trade', 'type', types), ...options('Contractor', 'contractor', contractors));
        select.value = before;
        if (select.selectedIndex < 0) select.value = '';
    }

    function statusText() {
        if (!project.value || !date.value) return 'Select a project and date to see who is present.';
        if (!loaded) return 'Loading who is present…';
        if (attendance === 'none') return 'Attendance is not marked for this site and date yet. Mark it and tap Check again, or save now and add the labour later.';
        if (attendance === 'rejected') return 'The attendance of this date was rejected. Correct it and tap Check again, or save now and add the labour later.';
        if (!people.length) return 'Nobody is marked present at this site on this date.';
        return attendance === 'waiting' ? 'The attendance is not approved yet, so this list can still change.' : '';
    }

    /** Shows the rows that fit the search and lists. A trade opens by itself while something is searched. */
    function filter(panel) {
        const rows = rowsOf.get(panel) || [];
        const words = part(panel, 'search').value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const who = part(panel, 'who').value;
        const [, kind, team] = part(panel, 'team').value.match(/^(type|contractor):(.*)$/) || [];
        const narrowed = Boolean(words.length || who || kind);

        rows.forEach(row => {
            row.matches = words.every(word => row.words.includes(word))
                && (who !== 'free' || (row.present && !row.elsewhere.length))
                && (who !== 'chosen' || row.box.checked)
                && (!kind || row.person[kind] === team);
        });
        new Set(rows.map(row => row.group)).forEach(group => {
            const shown = group.rows.filter(row => row.matches);
            const ticked = shown.filter(row => row.box.checked).length;
            const open = group.open || narrowed;
            group.node.hidden = !shown.length;
            part(group.node, 'rows').hidden = !open;
            shown.length && group.rows.forEach(row => { row.node.hidden = !row.matches; });
            part(group.node, 'open').setAttribute('aria-expanded', String(open));
            part(group.node, 'arrow').classList.toggle('rotate-90', open);
            part(group.node, 'title').textContent = `${group.title} (${shown.length})`;
            part(group.node, 'ticked').textContent = ticked ? `${ticked} chosen` : '';
            part(group.node, 'all').hidden = shown.length < 2;
            part(group.node, 'all').textContent = ticked === shown.length ? 'Untick all' : 'Tick all';
        });

        const shown = rows.filter(row => row.matches);
        const all = part(panel, 'all-shown');
        all.hidden = !narrowed || shown.length < 2;
        all.textContent = shown.every(row => row.box.checked) ? `Untick these ${shown.length}` : `Tick these ${shown.length}`;
        part(panel, 'nobody').hidden = !narrowed || shown.length > 0;
    }

    const workName = panel => {
        const operation = cardOf(panel).querySelector('[data-bible-operation]');
        return `Work ${numberOf(panel) + 1}${operation?.value ? ` (${operation.selectedOptions[0].text})` : ''}`;
    };

    const shortList = names => (names.length > NAMES_SHOWN
        ? `${names.slice(0, NAMES_SHOWN).join(', ')} and ${names.length - NAMES_SHOWN} more`
        : names.join(', '));

    /** Counts, "also on" notes and who is not on any work yet. */
    function refresh() {
        const all = panels();
        [...chosenBy.keys()].filter(panel => !panel.isConnected).forEach(panel => { chosenBy.delete(panel); rowsOf.delete(panel); });
        const names = new Map(all.map(panel => [panel, workName(panel)]));

        all.forEach(panel => {
            part(panel, 'ids').value = [...chosen(panel).keys()].join(',');
            part(panel, 'count').textContent = chosen(panel).size ? `${chosen(panel).size} labour chosen` : 'Select labour';
            part(panel, 'names').textContent = shortList([...chosen(panel).values()]);
            (rowsOf.get(panel) || []).filter(row => row.present).forEach(row => {
                row.elsewhere = [
                    ...all.filter(other => other !== panel && chosen(other).has(row.person.id)).map(other => names.get(other)),
                    ...row.person.saved_work,
                ];
                row.also.textContent = row.elsewhere.length ? `Also on ${row.elsewhere.join(', ')}` : '';
            });
            filter(panel);
        });

        const placed = new Set(all.flatMap(panel => [...chosen(panel).keys()]));
        const total = form.querySelector('[data-ref-summary="labour"]');
        if (total) total.textContent = placed.size;

        const free = people.filter(person => !placed.has(person.id) && !person.saved_work.length);
        overview.hidden = !people.length;
        part(overview, 'text').textContent = free.length
            ? `${people.length - free.length} of ${people.length} present labour are on a work. ${free.length} not on any work yet.`
            : `All ${people.length} present labour are on a work.`;
        part(overview, 'free').hidden = !free.length;
        part(overview, 'free-names').replaceChildren(...[...new Set(free.map(person => person.type))].map(type => {
            const line = document.createElement('p');
            line.textContent = `${type}: ${free.filter(person => person.type === type).map(person => person.name).join(', ')}`;
            return line;
        }));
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
        if (event.target.matches('[data-labour-panel] :is([data-search], [data-who], [data-team])')) filter(event.target.closest('[data-labour-panel]'));
    });
    form.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('[data-labour-panel] [data-search]')) event.preventDefault();
    });
    form.addEventListener('click', event => {
        const panel = event.target.closest('[data-labour-panel]');
        if (!panel) return;
        if (event.target.closest('[data-again]')) load();
        if (event.target.closest('[data-select]')) open(panel, part(panel, 'box').hidden);
        if (event.target.closest('[data-done]')) open(panel, false);
        if (event.target.closest('[data-all-shown]')) {
            const rows = rowsOf.get(panel).filter(row => row.matches);
            choose(panel, rows, rows.some(row => !row.box.checked));
        }
    });
    form.addEventListener('change', event => {
        if (event.target === project || event.target === date) load(true);
        else if (event.target.matches('[data-bible-picker] select')) refresh();
    });
    new MutationObserver(() => {
        panels().filter(panel => !rowsOf.has(panel)).forEach(draw);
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
