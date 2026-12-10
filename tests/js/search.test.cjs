const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');
const source = readFileSync(require('node:path').join(__dirname, '../../public/js/search.js'), 'utf8');

function target() {
    const listeners = new Map();
    return {
        addEventListener(type, listener) {
            if (!listeners.has(type)) listeners.set(type, []);
            listeners.get(type).push(listener);
        },
        dispatch(type, properties = {}) {
            const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...properties };
            for (const listener of listeners.get(type) || []) listener(event);
            return event;
        },
    };
}

function page(options = [{}], navigationType = 'navigate') {
    const timers = new Map();
    const window = target();
    window.performance = { getEntriesByType: () => [{ type: navigationType }] };
    let now = 0;
    let nextId = 0;
    const forms = options.map(option => {
        const input = Object.assign(target(), { value: option.value || '', defaultValue: option.value || '' });
        const form = Object.assign(target(), {
            method: option.method || 'get', input, requests: [], valid: true, attempts: 0,
            querySelector: () => option.missingInput ? null : input,
            reset() {
                if (!this.dispatch('reset').defaultPrevented) input.value = input.defaultValue;
            },
            requestSubmit() {
                this.attempts++;
                if (this.valid && !this.dispatch('submit').defaultPrevented) this.requests.push(input.value);
            },
        });
        if (option.unsupported) form.requestSubmit = undefined;
        return form;
    });
    runInNewContext(source, {
        document: { querySelectorAll: selector => selector === 'form[data-search-form]' ? forms : [] },
        window,
        setTimeout(fn, delay) { timers.set(++nextId, { fn, due: now + delay }); return nextId; },
        clearTimeout: id => timers.delete(id),
    });
    return {
        forms, window, timers,
        input(value, index = 0, event = {}) {
            forms[index].input.value = value;
            forms[index].input.dispatch('input', event);
        },
        tick(duration) {
            const end = now + duration;
            while (true) {
                const next = [...timers].sort((a, b) => a[1].due - b[1].due)[0];
                if (!next || next[1].due > end) break;
                now = next[1].due;
                timers.delete(next[0]);
                next[1].fn();
            }
            now = end;
        },
    };
}

test('search submits only after exactly 300 ms of inactivity', () => {
    const p = page();
    p.input('diagnostic');
    p.tick(299);
    assert.deepEqual(p.forms[0].requests, []);
    p.tick(1);
    assert.deepEqual(p.forms[0].requests, ['diagnostic']);
    p.tick(1000);
    assert.equal(p.forms[0].attempts, 1);
});

test('rapid typing and pasting restart the delay and submit only the final text', () => {
    const p = page();
    for (const value of ['d', 'di', 'diag', 'diagnostic SSD']) {
        p.input(value);
        p.tick(90);
    }
    p.tick(209);
    assert.equal(p.forms[0].attempts, 0);
    p.tick(1);
    assert.deepEqual(p.forms[0].requests, ['diagnostic SSD']);
    assert.equal(p.timers.size, 0);
});

test('clearing the search submits an empty value', () => {
    const p = page([{ value: 'SSD' }]);
    p.input('');
    p.tick(300);
    assert.deepEqual(p.forms[0].requests, ['']);
});

test('manual submission cancels pending automatic submission', () => {
    const p = page();
    p.input('client');
    p.tick(100);
    p.forms[0].requestSubmit();
    p.tick(1000);
    assert.deepEqual(p.forms[0].requests, ['client']);
    assert.equal(p.forms[0].attempts, 1);
});

test('native validation and submit cancellation are respected', () => {
    const p = page();
    p.forms[0].valid = false;
    p.input('test');
    p.tick(300);
    assert.equal(p.forms[0].attempts, 1);
    assert.deepEqual(p.forms[0].requests, []);
    p.forms[0].valid = true;
    p.forms[0].addEventListener('submit', event => event.preventDefault());
    p.input('autre');
    p.tick(300);
    assert.equal(p.forms[0].attempts, 2);
    assert.deepEqual(p.forms[0].requests, []);
});

test('IME composition waits until the completed text has been idle for 300 ms', () => {
    const p = page();
    p.input('a');
    p.forms[0].input.dispatch('compositionstart');
    p.input('あ', 0, { isComposing: true });
    p.tick(1000);
    assert.equal(p.forms[0].attempts, 0);
    p.forms[0].input.dispatch('compositionend');
    p.input('あ');
    p.tick(299);
    assert.equal(p.forms[0].attempts, 0);
    p.tick(1);
    assert.deepEqual(p.forms[0].requests, ['あ']);
});

test('reset and page navigation cancel stale pending searches', () => {
    for (const event of ['reset', 'pagehide', 'pageshow']) {
        const p = page();
        p.input('test');
        (event === 'reset' ? p.forms[0] : p.window).dispatch(event);
        p.tick(1000);
        assert.equal(p.forms[0].attempts, 0, event);
        assert.equal(p.timers.size, 0);
        p.input('suite');
        p.tick(300);
        assert.deepEqual(p.forms[0].requests, ['suite']);
    }
});

test('history and reload display the server values after the browser restores stale fields', () => {
    for (const [type, persisted] of [['back_forward', false], ['navigate', true], ['reload', false]]) {
        const p = page([{ value: 'URL originale' }], type);
        p.window.dispatch('pageshow', { persisted });
        p.forms[0].input.value = 'dernière saisie restaurée';
        p.tick(300);
        assert.equal(p.forms[0].input.value, 'URL originale');
        assert.equal(p.forms[0].attempts, 0);
    }
});

test('separate search forms keep independent timers', () => {
    const p = page([{}, {}]);
    p.input('client', 0);
    p.tick(100);
    p.input('produit', 1);
    p.tick(200);
    assert.deepEqual(p.forms[0].requests, ['client']);
    assert.deepEqual(p.forms[1].requests, []);
    p.tick(100);
    assert.deepEqual(p.forms[1].requests, ['produit']);
});

test('no automatic requests on POST, missing fields, or browsers without requestSubmit', () => {
    const p = page([{ method: 'post' }, { missingInput: true }, { unsupported: true }]);
    p.forms.forEach((form, index) => p.input('test', index));
    p.tick(1000);
    assert.ok(p.forms.every(form => form.attempts === 0));
    assert.equal(p.timers.size, 0);
    assert.doesNotThrow(() => page([]));
});
