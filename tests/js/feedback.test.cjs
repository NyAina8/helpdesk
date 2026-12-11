const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');
const source = readFileSync(require('node:path').join(__dirname, '../../public/js/feedback.js'), 'utf8');

function page(language = 'fr', options = {}) {
    class Element {
        constructor(tag) { this.tag = tag; this.attributes = {}; this.dataset = {}; this.children = []; this.disabled = false; }
        setAttribute(key, value) { this.attributes[key] = value; }
        removeAttribute(key) { delete this.attributes[key]; }
        append(...children) { this.children.push(...children); }
        replaceChildren(...children) { this.children = children; }
        after(element) { this.status = element; }
        set textContent(value) { this.children = [value]; }
        get textContent() { return this.children.map(child => typeof child === 'string' ? child : child.textContent).join(''); }
        remove() { this.removed = true; }
        addEventListener(type, listener) { (this.listeners ??= {})[type] = listener; }
        prepend(element) { this.children.unshift(element); }
    }
    class Form extends Element {
        constructor() {
            super('form'); this.buttons = [new Element('button'), new Element('button')]; this.buttons[1].disabled = true;
            this.field = new Element('input'); this.field.name = 'title'; this.field.value = 'Original entry';
            this.elements = [this.field, ...this.buttons]; this.method = 'post'; this.action = 'https://helpdesk.test/create';
        }
        querySelectorAll() { return this.buttons; }
        hasAttribute() { return !!options.network; }
        requestSubmit() {
            documentListeners.submit({ target: this, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } });
        }
    }
    const documentListeners = {};
    const windowListeners = {};
    const timers = new Map();
    let timerId = 0;
    const navigator = { onLine: true };
    const destinations = [];
    const body = options.network ? new Element('body') : undefined;
    class FormData {
        constructor(form) { this.values = form.elements.filter(e => e.name && !e.disabled).map(e => [e.name, e.value]); }
        append(name, value) { this.values.push([name, value]); }
    }
    runInNewContext(source, {
        document: {
            documentElement: { lang: language }, body,
            addEventListener: (type, listener) => { documentListeners[type] = listener; },
            createElement: tag => new Element(tag),
            createTextNode: text => text,
        },
        window: { addEventListener: (type, listener) => { windowListeners[type] = listener; },
            location: { href: 'https://helpdesk.test/create', origin: 'https://helpdesk.test', assign: url => destinations.push(url) } },
        navigator, fetch: options.fetch, FormData, URL, AbortController,
        DOMParser: class { parseFromString(text) { return { querySelector: () => ({ textContent: text }) }; } },
        HTMLFormElement: Form,
        setTimeout: (fn, ms) => { timers.set(++timerId, { fn, ms }); return timerId; },
        clearTimeout: id => timers.delete(id),
    });
    return {
        form: new Form(), listeners: documentListeners, window: windowListeners, navigator, body, destinations,
        submit(form) {
            const event = { target: form, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
            documentListeners.submit(event);
            return event;
        },
        tick(ms) {
            for (const [id, timer] of [...timers]) if (timer.ms <= ms && timers.has(id)) { timers.delete(id); timer.fn(); }
        },
        timers,
    };
}

test('native submit shows loading outside the busy form, prevents repeats, and releases after 15 seconds', () => {
    const p = page();
    const event = p.submit(p.form);
    assert.equal(event.defaultPrevented, false);
    assert.equal(p.form.attributes['aria-busy'], 'true');
    assert.match(p.form.status.textContent, /Chargement/);
    assert.equal(p.form.status.children[0].tag, 'progress');
    assert.equal(p.form.children.length, 0);
    p.tick(0);
    assert.equal(p.form.buttons[0].disabled, true);
    assert.equal(p.submit(p.form).defaultPrevented, true);
    p.tick(15000);
    assert.equal(p.form.attributes['aria-busy'], undefined);
    assert.equal(p.form.buttons[0].disabled, false);
    assert.equal(p.form.buttons[1].disabled, true);
    assert.equal(p.form.status.attributes.role, 'alert');
    assert.match(p.form.status.textContent, /Vérifiez si votre action a réussi/);
    assert.equal(p.form.status.children.length, 1); // No remaining progress indicator.
    assert.equal(p.timers.size, 0);
});

test('back navigation restores buttons and removes stale loading state', () => {
    const p = page();
    p.submit(p.form);
    p.tick(0);
    p.window.pageshow();
    assert.equal(p.form.buttons[0].disabled, false);
    assert.equal(p.form.status.textContent, '');
    assert.equal(p.timers.size, 0);
});

test('a submission cancelled by another handler does not leave a spinner running', () => {
    const p = page();
    const event = p.submit(p.form);
    event.preventDefault();
    p.tick(0);
    assert.equal(p.form.buttons[0].disabled, false);
    assert.equal(p.form.status.textContent, '');
    assert.equal(p.timers.size, 0);
});

test('invalid native fields have an accessible error and English pages use English loading text', () => {
    const p = page('en');
    p.listeners.invalid({ target: { form: p.form } });
    assert.match(p.form.status.textContent, /Error: complete/);
    assert.equal(p.form.status.attributes.role, 'alert');
    p.submit(p.form);
    assert.match(p.form.status.textContent, /Loading/);
    p.tick(15000);
    assert.match(p.form.status.textContent, /Check whether your action succeeded/);
});

test('notifications are dismissed only by an explicit click', () => {
    const p = page();
    let removed = false;
    const message = { remove: () => { removed = true; } };
    const button = { closest: () => message };
    assert.equal(p.timers.size, 0);
    assert.equal(removed, false);
    p.listeners.click({ target: { closest: () => button } });
    assert.equal(removed, true);
});

const flush = () => new Promise(resolve => setImmediate(resolve));
const success = { status: 200, ok: true, json: async () => ({ redirect: '/tickets/1' }) };

test('lost response retains exact body, blocks simultaneous sends and replays only on explicit retry', async () => {
    const calls = [];
    let fail;
    const p = page('fr', { network: true, fetch: (url, options) => {
        calls.push(options);
        return calls.length === 1 ? new Promise((resolve, reject) => { fail = reject; }) : Promise.resolve(success);
    } });
    p.submit(p.form);
    p.submit(p.form);
    assert.equal(calls.length, 1);
    assert.equal(p.form.field.disabled, true);
    fail(new TypeError('Network failure'));
    await flush();
    assert.match(p.form.status.textContent, /peut-être été enregistrée/);
    assert.equal(p.form.field.value, 'Original entry');
    const retry = p.form.status.children[1];
    retry.listeners.click();
    await flush();
    assert.equal(calls.length, 2);
    assert.equal(calls[0].body, calls[1].body);
    assert.deepEqual(calls[1].body.values, [['title', 'Original entry']]);
    assert.equal(calls[1].headers['X-Requested-With'], 'XMLHttpRequest');
    assert.equal(calls[1].credentials, 'same-origin');
    assert.equal(p.destinations[0], 'https://helpdesk.test/tickets/1');
    assert.equal(p.form.field.disabled, false); // Back navigation must not restore a locked form.
    assert.equal(p.form.buttons[1].disabled, true);
});

test('offline detection preserves editable inputs and reconnection never submits automatically', async () => {
    let calls = 0;
    const p = page('en', { network: true, fetch: async () => { calls++; return success; } });
    p.navigator.onLine = false;
    p.window.offline();
    p.submit(p.form);
    assert.match(p.body.children[0].textContent, /offline/);
    assert.equal(calls, 0);
    assert.equal(p.form.field.disabled, false);
    p.form.field.value = 'Edited while offline';
    p.navigator.onLine = true;
    p.window.online();
    assert.match(p.body.children[0].textContent, /nothing will be sent automatically/);
    assert.equal(calls, 0);
    p.form.status.children[1].listeners.click();
    await flush();
    assert.equal(calls, 1);
});

test('HTTP validation failures keep current DOM values and release original control states', async () => {
    const p = page('fr', { network: true, fetch: async () => ({ status: 422, text: async () => 'Titre invalide.' }) });
    p.submit(p.form);
    await flush();
    assert.match(p.form.status.textContent, /Titre invalide/);
    assert.equal(p.form.field.value, 'Original entry');
    assert.equal(p.form.field.disabled, false);
    assert.equal(p.form.buttons[1].disabled, true);
    assert.deepEqual(p.destinations, []);
});

test('a timed-out request is treated as unconfirmed and keeps its data for a safe retry', async () => {
    const p = page('fr', { network: true, fetch: (url, options) => new Promise((resolve, reject) => {
        options.signal.addEventListener('abort', () => reject(new Error('Timeout')));
    }) });
    p.submit(p.form);
    p.tick(15000);
    await flush();
    assert.match(p.form.status.textContent, /Aucune réponse reçue/);
    assert.equal(p.form.field.value, 'Original entry');
    assert.equal(p.form.field.disabled, true);
    assert.equal(p.form.attributes['aria-busy'], undefined);
    assert.equal(p.form.status.children[1].tag, 'button');
});
