// Shared across POS screens. The server-rendered receipt remains the source of truth.
import { BlePrinter, bluetoothSupported, loadPreferences } from './thermal-printer.js';

let working = false;
let connectedConfig = '';
const printer = new BlePrinter();
const autoAttempts = new Set();

export function prefersBle() {
    return loadPreferences().method === 'ble' && bluetoothSupported();
}

export function planPrint(prefs, { automatic = false, system = false, supported = false, connected = false } = {}) {
    if (automatic && !prefs.autoOpen) return 'skip';
    if (system || prefs.method !== 'ble' || !supported) return 'browser';
    if (connected) return 'ble';
    return automatic ? 'connect-needed' : 'connect';
}

export function receiptUrl(href, width, origin) {
    const url = new URL(href, origin);
    if (url.origin !== origin) throw new Error('Alamat nota tidak valid.');
    if (width === '58' || width === '80') url.searchParams.set('width', width);
    return url;
}

const contextSelector = 'meta[name="kesya-session-context"]';
const context = () => document.querySelector(contextSelector)?.content;
function checkSession(expected, signal) {
    signal?.throwIfAborted();
    if (!expected || expected !== context() || document.documentElement.style.visibility === 'hidden') {
        throw new Error('Sesi berubah. Muat ulang halaman sebelum mencetak.');
    }
}

async function loadReceipt(url, reference, expected, signal) {
    const controller = new AbortController();
    const abort = () => controller.abort();
    signal.addEventListener('abort', abort, { once: true });
    if (signal.aborted) abort();
    const timeout = setTimeout(abort, 20000);
    let response, body;
    try {
        response = await fetch(url, {
            credentials: 'same-origin', cache: 'no-store', redirect: 'error',
            headers: { Accept: 'text/html', 'X-Kesya-Session-Context': expected },
            signal: controller.signal,
        });
        if (response.ok && response.headers.get('Content-Type')?.includes('text/html')) body = await response.text();
    } finally {
        clearTimeout(timeout);
        signal.removeEventListener('abort', abort);
    }
    if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) {
        throw new Error('Nota gagal dimuat. Periksa sesi dan koneksi.');
    }
    const html = new DOMParser().parseFromString(body, 'text/html');
    const paper = html.getElementById('print-paper');
    // Never print a login/error page, another transaction, or another session.
    if (html.querySelector(contextSelector)?.content !== expected || paper?.dataset.reference !== reference
        || !['58', '80'].includes(paper.dataset.width)) {
        throw new Error('Nota tidak dapat diverifikasi. Muat ulang halaman dan coba lagi.');
    }
    checkSession(expected, signal);
    return paper;
}

async function printInDocument(paper, expected, signal) {
    const root = document.createElement('div');
    root.className = 'kesya-print-root';
    root.setAttribute('aria-hidden', 'true');
    root.inert = true;
    root.style.width = `${paper.dataset.width}mm`;
    const receipt = document.importNode(paper, true);
    root.append(receipt);
    // @page applies only while a receipt job is active; actual roll size is set in the driver.
    const pageStyle = document.createElement('style');
    pageStyle.textContent = '@page { margin: 0; }';
    document.body.append(root);
    let timer;
    try {
        // Do not open the print dialog before the original logo is available.
        const images = Promise.all([...receipt.querySelectorAll('img')].map(img => img.decode()));
        await Promise.race([images, new Promise((_, reject) => {
            timer = setTimeout(() => reject(new Error('Logo nota belum dimuat. Coba cetak kembali.')), 10000);
        })]);
        checkSession(expected, signal);
        document.head.append(pageStyle);
        document.documentElement.classList.add('kesya-printing');
        // Flush layout before invoking the native dialog.
        root.getBoundingClientRect();
        await new Promise((resolve, reject) => {
            let finished = false;
            const finish = (error) => {
                if (finished) return;
                finished = true;
                clearTimeout(fallback);
                window.removeEventListener('afterprint', afterPrint);
                signal.removeEventListener('abort', abort);
                if (error) reject(error); else resolve();
            };
            const afterPrint = () => finish();
            const abort = () => finish(new Error('Proses cetak dibatalkan karena halaman berubah.'));
            // Some browsers return from print() early; retain the receipt until afterprint.
            const fallback = setTimeout(() => finish(new Error('Browser tidak memberi konfirmasi dialog cetak. Periksa printer sebelum mencoba lagi.')), 120000);
            window.addEventListener('afterprint', afterPrint, { once: true });
            signal.addEventListener('abort', abort, { once: true });
            try { window.print(); } catch (error) { finish(error); }
        });
    } finally {
        clearTimeout(timer);
        document.documentElement.classList.remove('kesya-printing');
        pageStyle.remove();
        root.remove();
    }
}

/**
 * @param {string} href
 * @param {string} reference
 * @param {{ automatic?: boolean, system?: boolean, signal?: AbortSignal }} [options]
 */
export async function printReceipt(href, reference, { automatic = false, system = false, signal: externalSignal } = {}) {
    const prefs = loadPreferences();
    if (automatic && (!prefs.autoOpen || autoAttempts.has(reference))) return 'skip';
    if (working) throw new Error('Proses cetak lain sedang berjalan.');
    if (automatic) autoAttempts.add(reference);
    const controller = new AbortController();
    const signal = controller.signal;
    const abort = () => controller.abort();
    const sessionChanged = event => {
        if (event.key === 'kesya.session-context.v1' || event.key === null) abort();
    };
    externalSignal?.addEventListener('abort', abort, { once: true });
    if (externalSignal?.aborted) abort();
    window.addEventListener('pagehide', abort, { once: true });
    window.addEventListener('storage', sessionChanged);
    working = true;
    try {
        const expected = context();
        checkSession(expected, signal);
        const url = receiptUrl(href, prefs.width, location.origin);
        const config = `${prefs.service}:${prefs.characteristic}`;
        const connected = printer.connected && connectedConfig === config;
        const plan = planPrint(prefs, { automatic, system, supported: bluetoothSupported(), connected });
        if (plan === 'skip' || plan === 'connect-needed') return plan;
        if (plan === 'connect') {
            // Request the BLE device before fetching: the chooser needs the cashier's click.
            await printer.connect(prefs);
            connectedConfig = config;
        }
        const paper = await loadReceipt(url, reference, expected, signal);
        if (plan === 'ble' || plan === 'connect') {
            const text = [...paper.querySelectorAll('[data-print-text]')].map(el => el.textContent.trim()).join('\n');
            if (!text) throw new Error('Isi nota kosong.');
            checkSession(expected, signal);
            // Never retry/fallback automatically after sending bytes; the printer may have printed part of the job.
            signal.addEventListener('abort', disconnectPrinter, { once: true });
            try { await printer.print(text, paper.dataset.alignment || 'left'); }
            finally { signal.removeEventListener('abort', disconnectPrinter); }
            return 'ble-sent';
        }
        await printInDocument(paper, expected, signal);
        return 'browser';
    } finally {
        working = false;
        externalSignal?.removeEventListener('abort', abort);
        window.removeEventListener('pagehide', abort);
        window.removeEventListener('storage', sessionChanged);
    }
}

function disconnectPrinter() {
    printer.disconnect();
    connectedConfig = '';
}

if (typeof window !== 'undefined') {
    window.addEventListener('pagehide', disconnectPrinter);
    window.addEventListener('storage', event => {
        if (event.key === 'kesya.printer.v1' || event.key === 'kesya.session-context.v1' || event.key === null) disconnectPrinter();
    });
}
