import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../public/js/session-lifecycle.js', import.meta.url), 'utf8');
function setup({ context = 'session-A', result = { ok: true, json: async () => ({ context }) }, offline = false, storageFails = false } = {}) {
    const events = new Map();
    const docEvents = new Map();
    const writes = [];
    const calls = [];
    let reloads = 0;
    let tick;
    const document = {
        documentElement: { style: {} }, visibilityState: 'visible',
        querySelector: (name) => ({ content: name.includes('context') ? context : '/session/status' }),
        addEventListener: (name, handler) => docEvents.set(name, handler),
    };
    const window = {
        localStorage: { setItem: (...args) => { if (storageFails) throw Error('disabled'); writes.push(args); } },
        addEventListener: (name, handler) => events.set(name, handler),
        location: { reload: () => reloads++ },
        setInterval: (callback) => { tick = callback; },
        fetch: async (...args) => { calls.push(args); if (offline) throw Error('offline'); return result; },
    };
    runInNewContext(script, { window, document, AbortSignal });
    return { events, docEvents, writes, calls, document, reloads: () => reloads, tick: async () => { tick?.(); await new Promise(resolve => setImmediate(resolve)); } };
}

test('logout or account switch broadcasts a marker and hides old tab', () => {
    const a = setup();
    assert.deepEqual(a.writes, [['kesya.session-context.v1', 'session-A']]);
    a.events.get('storage')({ key: 'kesya.session-context.v1', newValue: '' });
    assert.equal(a.reloads(), 1);
    assert.equal(a.document.documentElement.style.visibility, 'hidden');
});

test('same context and unrelated storage changes are ignored', () => {
    const a = setup();
    a.events.get('storage')({ key: 'kesya.session-context.v1', newValue: 'session-A' });
    a.events.get('storage')({ key: 'other', newValue: 'B' });
    assert.equal(a.reloads(), 0);
});

test('heartbeat catches revocation even without local storage', async () => {
    const a = setup({ result: { ok: false }, storageFails: true });
    await a.tick();
    assert.equal(a.reloads(), 1);
    assert.equal(a.calls[0][1].headers['X-Kesya-Session-Context'], 'session-A');
    assert.equal(a.calls[0][1].cache, 'no-store');
});

test('heartbeat rejects a changed account context even for HTTP 200', async () => {
    const a = setup({ result: { ok: true, json: async () => ({ context: 'session-B' }) } });
    await a.tick();
    assert.equal(a.reloads(), 1);
});

test('hidden tab is covered and verified before showing its private content', async () => {
    const a = setup();
    a.document.visibilityState = 'hidden';
    a.docEvents.get('visibilitychange')();
    assert.equal(a.document.documentElement.style.visibility, 'hidden');
    await a.tick();
    assert.equal(a.calls.length, 0);
    a.document.visibilityState = 'visible';
    a.docEvents.get('visibilitychange')();
    assert.equal(a.document.documentElement.style.visibility, 'hidden');
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(a.document.documentElement.style.visibility, '');
    assert.equal(a.reloads(), 0);
});

test('offline private document fails closed and does not loop reloads', async () => {
    const a = setup({ offline: true });
    await a.tick();
    await a.tick();
    assert.equal(a.reloads(), 1);
    assert.equal(a.document.documentElement.style.visibility, 'hidden');
});

test('guest document broadcasts logout but does not poll', async () => {
    const a = setup({ context: '' });
    assert.deepEqual(a.writes, [['kesya.session-context.v1', '']]);
    await a.tick();
    assert.equal(a.calls.length, 0);
    a.events.get('storage')({ key: 'kesya.session-context.v1', newValue: 'session-B' });
    assert.equal(a.reloads(), 1);
});

test('throttled heartbeat hides private content without triggering a reload storm', async () => {
    const a = setup({ result: { ok: false, status: 429, headers: { get: () => '60' } } });
    await a.tick();
    await a.tick();
    assert.equal(a.document.documentElement.style.visibility, 'hidden');
    assert.equal(a.reloads(), 0);
    assert.equal(a.calls.length, 1);
});
