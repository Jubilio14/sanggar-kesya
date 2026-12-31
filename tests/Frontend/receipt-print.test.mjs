import test from 'node:test';
import assert from 'node:assert/strict';
import { planPrint, receiptUrl } from '../../resources/js/lib/receipt-print.js';

const browser = { method: 'browser', autoOpen: true };
const ble = { method: 'ble', autoOpen: true };

test('manual and automatic browser prints stay on the system printing path', () => {
    assert.equal(planPrint(browser), 'browser');
    assert.equal(planPrint(browser, { automatic: true }), 'browser');
    assert.equal(planPrint({ ...browser, autoOpen: false }, { automatic: true }), 'skip');
});

test('BLE connection requires explicit action and unsupported browsers use system print', () => {
    assert.equal(planPrint(ble, { supported: true }), 'connect');
    assert.equal(planPrint(ble, { supported: true, automatic: true }), 'connect-needed');
    assert.equal(planPrint(ble, { supported: true, connected: true, automatic: true }), 'ble');
    assert.equal(planPrint(ble, { supported: false }), 'browser');
    assert.equal(planPrint(ble, { supported: true, connected: true, system: true }), 'browser');
    assert.equal(planPrint({ ...ble, autoOpen: false }, { automatic: true, supported: true, connected: true }), 'skip');
});

test('server receipt URL preserves template width and restricts origin', () => {
    const origin = 'https://kesya.example';
    assert.equal(receiptUrl('/pos/rentals/ABC/receipt', 'template', origin).href, origin + '/pos/rentals/ABC/receipt');
    assert.equal(receiptUrl('/pos/rentals/ABC/receipt', '58', origin).search, '?width=58');
    assert.equal(receiptUrl(origin + '/pos/rentals/ABC/receipt', '80', origin).search, '?width=80');
    assert.throws(() => receiptUrl('https://other.example/receipt', '58', origin), /valid/);
});

import { printReceipt } from '../../resources/js/lib/receipt-print.js';

function mockReceiptPage({ reference = 'TEST', width = '58', session = 'session-test', responseSession = session } = {}) {
    const originals = new Map();
    function install(key, value) {
        originals.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
        Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
    }
    const classes = new Set();
    const nodes = new Set();
    const paper = { dataset: { reference, width, alignment: 'left' }, querySelectorAll: () => [] };
    const el = () => ({
        style: {}, append() {}, setAttribute() {}, remove() { nodes.delete(this); },
        getBoundingClientRect() { return {}; },
    });
    const doc = {
        querySelector: () => ({ content: session }),
        createElement: el, importNode: node => node,
        documentElement: { style: {}, classList: { add: v => classes.add(v), remove: v => classes.delete(v) } },
        body: { append: node => nodes.add(node) }, head: { append: node => nodes.add(node) },
    };
    const requests = [];
    const win = new EventTarget();
    let prints = 0;
    win.print = () => {
        prints++;
        assert.ok(classes.has('kesya-printing'));
        assert.equal([...nodes].find(node => node.className === 'kesya-print-root').style.width, width + 'mm');
    };
    install('document', doc);
    install('window', win);
    install('location', { origin: 'https://kesya.example' });
    install('localStorage', { getItem: () => JSON.stringify({ autoOpen: true }) });
    install('DOMParser', class {
        parseFromString() { return { querySelector: () => ({ content: responseSession }), getElementById: () => paper }; }
    });
    install('fetch', async (url, options) => {
        requests.push([url.toString(), options]);
        return new Response('<html></html>', { headers: { 'Content-Type': 'text/html' } });
    });
    return {
        win, classes, nodes, requests, get prints() { return prints; },
        restore() { for (const [key, descriptor] of originals) { if (descriptor) Object.defineProperty(globalThis, key, descriptor); else delete globalThis[key]; } },
    };
}

test('native dialog prints only prepared server receipt and cleans up afterprint', async () => {
    const env = mockReceiptPage({ reference: 'AUTO-TEST', width: '80' });
    try {
        const job = printReceipt('/pos/rentals/AUTO-TEST/receipt', 'AUTO-TEST', { automatic: true });
        await new Promise(resolve => setImmediate(resolve));
        assert.equal(env.prints, 1);
        assert.equal(env.nodes.size, 2);
        assert.equal(env.requests[0][1].cache, 'no-store');
        assert.equal(env.requests[0][1].headers['X-Kesya-Session-Context'], 'session-test');
        await assert.rejects(printReceipt('/pos/rentals/AUTO-TEST/receipt', 'AUTO-TEST'), /sedang berjalan/);
        env.win.dispatchEvent(new Event('afterprint'));
        assert.equal(await job, 'browser');
        assert.equal(env.nodes.size, 0);
        assert.equal(env.classes.size, 0);
        assert.equal(await printReceipt('/pos/rentals/AUTO-TEST/receipt', 'AUTO-TEST', { automatic: true }), 'skip');
    } finally { env.restore(); }
});

test('incorrect transaction or session never opens a print dialog', async () => {
    const env = mockReceiptPage({ reference: 'WRONG' });
    try {
        await assert.rejects(printReceipt('/pos/rentals/EXPECTED/receipt', 'EXPECTED'), /diverifikasi/);
        assert.equal(env.prints, 0);
        assert.equal(env.nodes.size, 0);
    } finally { env.restore(); }

    const changed = mockReceiptPage({ responseSession: 'other-account' });
    try {
        await assert.rejects(printReceipt('/pos/rentals/TEST/receipt', 'TEST'), /diverifikasi/);
        assert.equal(changed.prints, 0);
    } finally { changed.restore(); }
});

test('leaving transaction before afterprint removes the isolated print layout', async () => {
    const env = mockReceiptPage();
    const controller = new AbortController();
    try {
        const job = printReceipt('/pos/rentals/TEST/receipt', 'TEST', { signal: controller.signal });
        await new Promise(resolve => setImmediate(resolve));
        assert.equal(env.prints, 1);
        controller.abort();
        await assert.rejects(job, /dibatalkan/);
        assert.equal(env.nodes.size, 0);
        assert.equal(env.classes.size, 0);
    } finally { env.restore(); }
});
