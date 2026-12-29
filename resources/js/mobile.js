import '../css/mobile.css';

/*
|--------------------------------------------------------------------------
| Ravion DPR phone app
|--------------------------------------------------------------------------
|
| - Service worker registration and the "install this app" card.
| - A bar that says when the phone has no signal.
| - Entry forms keep what was typed on the phone until the server confirms
|   that it was saved, and check signal and login before submitting.
| - Camera photos are made smaller before upload.
|
| Form handling only runs at phone width or inside the installed app, so
| desktop forms behave exactly as before.
|
*/

const FORM_PATH = /^\/(labour-attendances|work-done|material-received|material-consumed|material-requirements|site-issues|site-photos|tomorrow-plans|machinery-daily-usages|dprs)\/(create|\d+\/edit)$/;
const FORM_LABELS = {
    'labour-attendances': 'Labour attendance',
    'work-done': 'Work done',
    'material-received': 'Material received',
    'material-consumed': 'Material consumed',
    'material-requirements': 'Material required',
    'site-issues': 'Site issue',
    'site-photos': 'Site photos',
    'tomorrow-plans': 'Tomorrow plan',
    'machinery-daily-usages': 'Machinery log',
    dprs: 'DPR',
};

const DRAFT_PREFIX = 'ravion-draft:';
const DRAFT_MAX_AGE = 3 * 24 * 60 * 60 * 1000;
const SESSION_TIMEOUT = 10000;
const PHOTO_MAX_EDGE = 1920;
const PHOTO_KEEP_BELOW = 1024 * 1024;

const meta = name => document.querySelector(`meta[name="${name}"]`)?.content || '';
const userId = meta('ravion-user');
const isInstalled = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
const isPhone = () => isInstalled() || window.matchMedia('(max-width: 1023px)').matches;

function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
}

function button(text, className, onClick) {
    const node = element('button', className, text);
    node.type = 'button';
    node.addEventListener('click', onClick);
    return node;
}

/* ---------------------------------------------------------------- Notices */

let notice = null;

function showNotice(message, action = null) {
    notice?.remove();
    notice = element('div', 'ravion-notice');
    notice.setAttribute('role', 'alert');
    notice.append(element('p', '', message));

    const actions = element('div', 'ravion-actions');
    if (action) actions.append(action);
    actions.append(button('Close', 'ravion-button', () => notice?.remove()));
    notice.append(actions);
    document.body.append(notice);
}

function setupConnectionBar() {
    const bar = element('div', 'ravion-offline-bar', 'No internet connection');
    bar.setAttribute('role', 'status');
    bar.hidden = navigator.onLine;
    document.body.prepend(bar);

    window.addEventListener('offline', () => { bar.hidden = false; });
    window.addEventListener('online', () => { bar.hidden = true; });
}

/* ----------------------------------------------------------------- Drafts */

function readDrafts() {
    const drafts = [];

    try {
        Object.keys(localStorage)
            .filter(key => key.startsWith(DRAFT_PREFIX))
            .forEach(key => {
                try {
                    const draft = JSON.parse(localStorage.getItem(key));

                    if (Date.now() - draft.savedAt > DRAFT_MAX_AGE) {
                        localStorage.removeItem(key);
                    } else if (String(draft.user) === userId) {
                        drafts.push({ ...draft, key });
                    }
                } catch {
                    localStorage.removeItem(key);
                }
            });
    } catch {
        // Storage is blocked on this phone; forms still work without drafts.
    }

    return drafts;
}

function writeDraft(key, draft) {
    try {
        localStorage.setItem(key, JSON.stringify(draft));
        return true;
    } catch {
        return false;
    }
}

function dropDraft(key) {
    try {
        localStorage.removeItem(key);
    } catch {
        // Nothing was stored.
    }
}

/** Typed values as [name, value] pairs. Files cannot be kept. */
function formFields(form) {
    const pairs = Array.from(new FormData(form).entries())
        .filter(([name, value]) => typeof value === 'string' && !name.startsWith('_'));

    // Labour who were not marked are not part of the attendance sheet.
    const unmarked = new Set(
        pairs
            .filter(([name, value]) => name.endsWith('[attendance_status_id]') && value === '')
            .map(([name]) => name.slice(0, -'[attendance_status_id]'.length))
    );

    return pairs.filter(([name]) => !unmarked.has(name.slice(0, name.lastIndexOf('['))));
}

function restoreDraft(draft) {
    const form = element('form');
    form.method = 'POST';
    form.action = '/app/restore-draft';
    form.hidden = true;

    Object.entries({
        _token: meta('csrf-token'),
        path: draft.path,
        query: draft.query,
        fields: JSON.stringify(draft.fields),
    }).forEach(([name, value]) => {
        const input = element('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.append(input);
    });

    document.body.append(form);
    form.submit();
}

function draftCard(draft) {
    const module = draft.path.split('/')[1];
    const time = new Date(draft.savedAt).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
    const card = element('section', 'ravion-card');

    card.append(
        element('h2', '', `Unsaved entry: ${FORM_LABELS[module] || 'Form'}`),
        element('p', '', draft.sentAt
            ? `Kept from ${time}. It was sent, but the phone got no confirmation. Check the list first so it isn't entered twice.`
            : `Kept on this phone from ${time}.${draft.hadPhotos ? ' Photos need to be added again.' : ''}`)
    );

    const actions = element('div', 'ravion-actions');
    actions.append(
        button('Restore', 'ravion-button ravion-button-primary', () => restoreDraft(draft)),
        button('Discard', 'ravion-button', () => {
            if (window.confirm('Discard this unsaved entry?')) {
                dropDraft(draft.key);
                card.remove();
            }
        })
    );
    card.append(actions);

    return card;
}

/* ------------------------------------------------------------ Entry forms */

function entryForm() {
    if (!FORM_PATH.test(window.location.pathname)) return null;

    return Array.from(document.querySelectorAll('main form'))
        .find(form => form.method === 'post' && form.querySelector('select, textarea')) || null;
}

/** Resolves to true when it is safe to submit. */
async function readyToSubmit(form) {
    const kept = form.ravionKeepDraft?.() !== false;
    const keptText = kept ? ' Your entries are kept on this phone.' : ' Keep this page open so your entries are not lost.';
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), SESSION_TIMEOUT);
    let session;

    try {
        const response = await fetch('/app/session', {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            signal: controller.signal,
        });

        // The server answered but not as expected: let the normal submit decide.
        if (!response.ok || !response.headers.get('content-type')?.includes('json')) return true;

        session = await response.json();
    } catch {
        showNotice(`Not saved yet: there is no connection to the server.${keptText} Tap Save again when you have signal.`);
        return false;
    } finally {
        clearTimeout(timer);
    }

    if (!session.user_id || String(session.user_id) !== userId) {
        const login = element('a', 'ravion-button ravion-button-primary', 'Log in');
        login.href = session.user_id ? '/app' : '/login';
        showNotice(`Not saved yet: your login has expired.${keptText} Log in again, then tap Restore.`, login);
        return false;
    }

    document.querySelectorAll('input[name="_token"]').forEach(input => { input.value = session.token; });

    return true;
}

function setupEntryForm(form) {
    const key = `${DRAFT_PREFIX}${userId}:${window.location.pathname}${window.location.search}`;
    let baseline = null;
    let timer = null;
    let checking = false;
    let approved = false;
    let sent = false;

    const snapshot = () => JSON.stringify(formFields(form));

    // Returns false only when there was something to keep and it failed.
    form.ravionKeepDraft = (sentAt = null) => {
        clearTimeout(timer);
        timer = null;

        const fields = snapshot();
        if (!sentAt && (baseline === null || fields === baseline)) return true;

        return writeDraft(key, {
            user: userId,
            path: window.location.pathname,
            query: window.location.search,
            fields: JSON.parse(fields),
            hadPhotos: Array.from(form.querySelectorAll('input[type="file"]')).some(input => input.files.length > 0),
            savedAt: Date.now(),
            sentAt,
        });
    };

    form.ravionMarkSent = () => {
        sent = true;
        form.ravionKeepDraft(Date.now());
    };

    // Used by screens that submit from their own script.
    form.ravionReady = async () => {
        if (checking || sent) return false;
        checking = true;
        try {
            return await readyToSubmit(form);
        } finally {
            checking = false;
        }
    };

    const start = event => {
        if (event.isTrusted && baseline === null) baseline = snapshot();
    };
    const changed = event => {
        if (!event.isTrusted || baseline === null || sent) return;
        clearTimeout(timer);
        timer = setTimeout(() => form.ravionKeepDraft(), 700);
    };

    ['pointerdown', 'keydown', 'focusin'].forEach(type => form.addEventListener(type, start, true));
    ['input', 'change', 'click'].forEach(type => form.addEventListener(type, changed));

    const flush = () => { if (timer !== null && !sent) form.ravionKeepDraft(); };
    document.addEventListener('visibilitychange', () => { if (document.hidden) flush(); });
    window.addEventListener('pagehide', flush);
    window.addEventListener('pageshow', event => { if (event.persisted) sent = false; });

    // Capture on window, so this runs before the page's own submit code.
    window.addEventListener('submit', async event => {
        if (event.target !== form) return;

        if (approved) {
            approved = false;
            // The page's own checks may still stop the submit.
            setTimeout(() => { if (!event.defaultPrevented) form.ravionMarkSent(); }, 0);
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        const submitter = event.submitter;

        if (await form.ravionReady()) {
            approved = true;
            form.requestSubmit(submitter?.isConnected && submitter.form === form ? submitter : undefined);
            approved = false;
        }
    }, true);
}

/* ----------------------------------------------------------------- Photos */

async function smallerPhoto(file) {
    if (!file.type.startsWith('image/') || file.size <= PHOTO_KEEP_BELOW) return file;

    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, PHOTO_MAX_EDGE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.82));
        if (!blob || blob.size >= file.size) return file;

        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', {
            type: 'image/jpeg',
            lastModified: file.lastModified,
        });
    } catch {
        return file;
    }
}

function setupPhotos() {
    document.addEventListener('change', async event => {
        const input = event.target;

        if (
            !event.isTrusted
            || !(input instanceof HTMLInputElement)
            || input.type !== 'file'
            || !input.accept.includes('image')
            || !Array.from(input.files).some(file => file.size > PHOTO_KEEP_BELOW)
        ) return;

        // Hold the page's own handler until the smaller files are in place.
        event.stopImmediatePropagation();

        const transfer = new DataTransfer();
        for (const file of Array.from(input.files)) transfer.items.add(await smallerPhoto(file));

        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }, true);
}

/* ---------------------------------------------------------------- Install */

let installPrompt = null;

window.addEventListener('beforeinstallprompt', event => {
    if (!isPhone()) return;
    event.preventDefault();
    installPrompt = event;
    showInstallCard();
});

function showInstallCard() {
    const slot = document.querySelector('[data-ravion-install]');
    if (!slot || slot.childElementCount || isInstalled()) return;

    const isApple = /iphone|ipad|ipod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (!installPrompt && !isApple) return;

    try {
        if (localStorage.getItem('ravion-install-dismissed')) return;
    } catch {
        // Show the card.
    }

    const card = element('section', 'ravion-card');
    const actions = element('div', 'ravion-actions');

    card.append(
        element('h2', '', 'Add Ravion to your phone'),
        element('p', '', installPrompt
            ? 'Open it from your home screen like any other app.'
            : 'In Safari, tap the Share button, then "Add to Home Screen".')
    );

    if (installPrompt) {
        actions.append(button('Install', 'ravion-button ravion-button-primary', async () => {
            const prompt = installPrompt;
            installPrompt = null;
            card.remove();
            await prompt?.prompt();
        }));
    }

    actions.append(button('Not now', 'ravion-button', () => {
        try {
            localStorage.setItem('ravion-install-dismissed', '1');
        } catch {
            // It will be offered again next time.
        }
        card.remove();
    }));

    card.append(actions);
    slot.append(card);
}

/* ------------------------------------------------------------------ Start */

function start() {
    // Login and other public pages carry no signed-in user.
    if (!userId || !isPhone()) return;

    const greeting = document.querySelector('[data-greeting]');
    if (greeting) {
        const hour = new Date().getHours();
        greeting.textContent = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
    }

    setupConnectionBar();
    setupPhotos();
    showInstallCard();

    const here = window.location.pathname + window.location.search;
    let drafts = readDrafts();

    // The server confirmed a save, so what was sent no longer needs keeping.
    if (meta('ravion-saved')) {
        drafts.filter(draft => draft.sentAt).forEach(draft => dropDraft(draft.key));
        drafts = drafts.filter(draft => !draft.sentAt);
    }

    const form = entryForm();

    if (form) {
        setupEntryForm(form);

        // After a validation error or a restore the form is already filled in.
        if (!meta('ravion-refilled')) {
            const draft = drafts.find(item => item.path + item.query === here);
            if (draft) form.before(draftCard(draft));
        }
    }

    document.querySelector('[data-ravion-drafts]')?.append(...drafts.map(draftCard));
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js')
            .catch(error => console.error('Ravion DPR service worker registration failed:', error));
    });
}
