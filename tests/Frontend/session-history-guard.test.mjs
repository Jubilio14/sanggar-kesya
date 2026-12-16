import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../public/js/session-history-guard.js', import.meta.url), 'utf8');
function setup(state = null) {
    const events = new Map();
    let reloads = 0;
    const document = { documentElement: { style: {} } };
    const history = { state, replaceState: (next) => { history.state = next; } };
    const window = { history, addEventListener: (name, handler, options) => events.set(name, { handler, options }), location: { reload: () => reloads++ } };
    runInNewContext(script, { window, document });
    return { events, document, history, reloads: () => reloads };
}
test('normal document load does not reload', () => {
    const app = setup();
    app.events.get('pageshow').handler({ persisted: false });
    assert.equal(app.reloads(), 0);
});
test('bfcache hides old document and reloads from server on restore', () => {
    const app = setup();
    app.events.get('pagehide').handler({ persisted: true });
    assert.equal(app.document.documentElement.style.visibility, 'hidden');
    app.events.get('pageshow').handler({ persisted: true });
    assert.equal(app.reloads(), 1);
});
test('inertia history restoration is intercepted before old props render', () => {
    const app = setup();
    const listener = app.events.get('popstate');
    assert.equal(listener.options.capture, true);
    let stopped = false;
    listener.handler({ state: { page: {} }, stopImmediatePropagation: () => { stopped = true; } });
    assert.equal(stopped, true);
    assert.equal(app.reloads(), 1);
    assert.equal(app.document.documentElement.style.visibility, 'hidden');
});
test('unrelated history events and repeated restoration do not cause reload loops', () => {
    const app = setup();
    app.events.get('popstate').handler({ state: null });
    assert.equal(app.reloads(), 0);
    app.events.get('pageshow').handler({ persisted: true });
    app.events.get('pageshow').handler({ persisted: true });
    assert.equal(app.reloads(), 1);
});

test('fresh server document discards stale inertia history before initial rendering', () => {
    const app = setup({ page: { props: { old: true } } });
    assert.equal(app.history.state, null);
    assert.equal(app.reloads(), 0);
});
