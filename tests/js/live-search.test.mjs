import test from 'node:test';
import assert from 'node:assert/strict';
import { setupLiveSearch } from '../../resources/js/live-search.js';

function emitter(extra = {}) {
    const listeners = {};
    return {
        querySelectorAll() { return []; },
        ...extra,
        addEventListener(name, callback) { listeners[name] = callback; },
        fire(name, extra = {}) {
            const event = { preventDefault() { this.prevented = true; }, ...extra };
            listeners[name]?.(event);
            return event;
        },
    };
}

function harness() {
    const timers = new Map();
    let timerId = 0;
    const search = emitter({ name: 'search', value: '', selectionStart: 2, selectionEnd: 2 });
    const role = { name: 'role', value: 'fo', tagName: 'SELECT' };
    const perPage = { name: 'per_page', value: '25', tagName: 'SELECT' };
    const status = { textContent: '' };
    const results = emitter({ innerHTML: 'old rows', attributes: {}, setAttribute(key, value) { this.attributes[key] = value; } });
    const form = emitter({
        action: 'http://localhost/users', dataset: { liveSearch: 'users-results' },
        elements: [search, role, perPage],
        querySelector(selector) { return selector === '[name="search"]' ? search : status; },
    });
    globalThis.document = { activeElement: search, getElementById() { return results; }, querySelectorAll() { return []; } };
    const location = { href: 'http://localhost/users?page=3', origin: 'http://localhost', assign() { throw new Error('Unexpected navigation'); } };
    globalThis.window = emitter({ location, history: { state: null, replaceState(state, title, url) { location.href = String(url); } } });
    globalThis.FormData = class {
        constructor(form) { this.entries = form.elements.map(({ name, value }) => [name, value]); }
        [Symbol.iterator]() { return this.entries[Symbol.iterator](); }
    };
    globalThis.setTimeout = (callback, delay) => { timers.set(++timerId, { callback, delay }); return timerId; };
    globalThis.clearTimeout = (id) => timers.delete(id);
    const requests = [];
    globalThis.fetch = (url, options) => new Promise((resolve, reject) => requests.push({ url: new URL(url), ...options, resolve, reject }));
    setupLiveSearch(form);
    return {
        form, search, role, results, status, requests, timers, location,
        flush() { const callbacks = [...timers.values()]; timers.clear(); callbacks.forEach(({ callback }) => callback()); },
        respond(index, html, ok = true) {
            requests[index].resolve({ ok, redirected: false, headers: new Map([['X-Live-Search', '1']]), text: async () => html });
        },
    };
}

async function settle() {
    for (let i = 0; i < 6; i++) await Promise.resolve();
}

test('typing waits 500 ms, keeps the input and caret, and updates only results', async () => {
    const h = harness();
    h.search.value = 'an'; h.search.fire('input');
    h.search.value = 'andi'; h.search.fire('input');
    assert.equal(h.requests.length, 0);
    assert.equal(h.timers.size, 1);
    assert.equal([...h.timers.values()][0].delay, 500);
    h.flush();
    assert.equal(h.requests[0].url.searchParams.get('search'), 'andi');
    assert.equal(h.requests[0].url.searchParams.get('role'), 'fo');
    assert.equal(h.requests[0].url.searchParams.has('page'), false);
    assert.equal(h.results.innerHTML, 'old rows');
    h.respond(0, 'andi rows'); await settle();
    assert.equal(h.results.innerHTML, 'andi rows');
    assert.equal(document.activeElement, h.search);
    assert.equal(h.search.selectionStart, 2);
    assert.equal(h.search.value, 'andi');
    assert.equal(h.results.attributes['aria-busy'], 'false');
});

test('new input immediately invalidates old responses, including during the debounce delay', async () => {
    const h = harness();
    h.search.value = 'wrong'; h.search.fire('input'); h.flush();
    h.search.value = 'right'; h.search.fire('input');
    assert.equal(h.requests[0].signal.aborted, true);
    h.respond(0, 'stale rows'); await settle();
    assert.equal(h.results.innerHTML, 'old rows');
    h.flush(); h.respond(1, 'right rows'); await settle();
    assert.equal(h.results.innerHTML, 'right rows');
    h.respond(0, 'stale rows again'); await settle();
    assert.equal(h.results.innerHTML, 'right rows');
});

test('Enter, filters and pagination load immediately and preserve active search', async () => {
    const h = harness();
    h.search.value = 'andi'; h.search.fire('input');
    assert.equal(h.form.fire('submit').prevented, true);
    assert.equal(h.requests.length, 1);
    assert.equal(h.timers.size, 0);
    h.respond(0, 'filtered rows'); await settle();
    const page = h.results.fire('click', { button: 0, target: { closest() { return { href: 'http://localhost/users?page=2' }; } } });
    assert.equal(page.prevented, true);
    assert.equal(h.requests[1].url.searchParams.get('page'), '2');
    assert.equal(h.requests[1].url.searchParams.get('search'), 'andi');
    assert.equal(h.requests[1].url.searchParams.get('per_page'), '25');
    h.role.value = 'staff'; h.form.fire('change', { target: h.role });
    assert.equal(h.requests[2].url.searchParams.get('role'), 'staff');
    assert.equal(h.requests[2].url.searchParams.has('page'), false);
});

test('failure keeps previous results and the search editable; clearing searches again', async () => {
    const h = harness();
    h.search.value = 'andi'; h.form.fire('submit');
    h.respond(0, 'error', false); await settle();
    assert.equal(h.results.innerHTML, 'old rows');
    assert.match(h.status.textContent, /Pencarian gagal/);
    assert.equal(document.activeElement, h.search);
    h.search.value = ''; h.search.fire('input'); h.flush();
    assert.equal(h.requests[1].url.searchParams.get('search'), '');
    h.respond(1, 'all rows'); await settle();
    assert.equal(h.results.innerHTML, 'all rows');
});

test('IME composition waits for completed input before searching', () => {
    const h = harness();
    h.search.fire('compositionstart'); h.search.value = 'input'; h.search.fire('input');
    h.flush(); assert.equal(h.requests.length, 0);
    h.search.fire('compositionend'); h.flush();
    assert.equal(h.requests.length, 1);
});


test('date filters load immediately and remain included in searches and pagination', () => {
    const h = harness();
    const date = { name: 'tanggal', value: '2026-11-12', type: 'date', tagName: 'INPUT' };
    h.form.elements.push(date);
    h.search.value = 'andi';
    h.form.fire('change', { target: date });
    assert.equal(h.requests.length, 1);
    assert.equal(h.requests[0].url.searchParams.get('tanggal'), '2026-11-12');
    assert.equal(h.requests[0].url.searchParams.get('search'), 'andi');
});

test('photo type choices update the hidden filter and gallery metadata without replacing search', async () => {
    const h = harness();
    const type = { name: 'tipe', value: 'CHECK_IN', type: 'hidden', tagName: 'INPUT', defaultValue: 'CHECK_IN' };
    h.form.elements.push(type);
    function choice(value) {
        const classes = new Set();
        return {
            value, dataset: { liveChoice: 'tipe', liveActiveClass: 'selected', liveInactiveClass: 'idle' },
            classList: { remove(...values) { values.forEach(v => classes.delete(v)); }, add(...values) { values.forEach(v => classes.add(v)); } },
            setAttribute(key, value) { this[key] = value; }, classes,
        };
    }
    const first = choice('CHECK_IN');
    const outfit = choice('OUTFIT');
    h.form.querySelectorAll = () => [first, outfit];
    h.form.querySelector = selector => selector.startsWith('input[') ? type : selector === '[name="search"]' ? h.search : h.status;
    const label = { dataset: { liveDisplay: 'photo-count' }, textContent: '12' };
    document.querySelectorAll = () => [label];
    h.results.querySelectorAll = () => [{ dataset: { liveMeta: 'photo-count' }, textContent: '3' }];
    const event = h.form.fire('click', { target: { closest() { return outfit; } } });
    assert.equal(event.prevented, true);
    assert.equal(type.value, 'OUTFIT');
    assert.equal(outfit['aria-pressed'], 'true');
    assert.equal(first['aria-pressed'], 'false');
    assert.equal(h.requests[0].url.searchParams.get('tipe'), 'OUTFIT');
    h.respond(0, 'outfit gallery'); await settle();
    assert.equal(label.textContent, '3');
    assert.equal(document.activeElement, h.search);
});
