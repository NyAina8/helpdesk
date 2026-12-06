const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');
const source = readFileSync(require('node:path').join(__dirname, '../../public/js/feedback.js'), 'utf8');

function page(language = 'fr') {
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
    }
    class Form extends Element {
        constructor() { super('form'); this.buttons = [new Element('button'), new Element('button')]; this.buttons[1].disabled = true; }
        querySelectorAll() { return this.buttons; }
    }
    const documentListeners = {};
    const windowListeners = {};
    const timers = new Map();
    let timerId = 0;
    runInNewContext(source, {
        document: {
            documentElement: { lang: language },
            addEventListener: (type, listener) => { documentListeners[type] = listener; },
            createElement: tag => new Element(tag),
            createTextNode: text => text,
        },
        window: { addEventListener: (type, listener) => { windowListeners[type] = listener; } },
        HTMLFormElement: Form,
        setTimeout: (fn, ms) => { timers.set(++timerId, { fn, ms }); return timerId; },
        clearTimeout: id => timers.delete(id),
    });
    return {
        form: new Form(), listeners: documentListeners, window: windowListeners,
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
