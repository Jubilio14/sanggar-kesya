import { BlePrinter, bluetoothSupported, loadPreferences, savePreferences, defaults } from './lib/thermal-printer.js';

const byId = id => document.getElementById(id);
const form = byId('printer-form');
const status = byId('printer-status');
const controls = [byId('ble-connect'), byId('ble-print'), byId('ble-disconnect'), byId('system-print'), byId('printer-save'), byId('printer-reset')].filter(Boolean);
let prefs = loadPreferences();
let working = false;
const notify = message => { if (status) status.textContent = message; };
const printer = new BlePrinter(notify);
function refresh() {
    const supported = bluetoothSupported();
    for (const el of controls) el.disabled = working;
    if (byId('ble-connect')) byId('ble-connect').disabled = working || !supported || prefs.method !== 'ble' || printer.connected;
    if (byId('ble-print')) byId('ble-print').disabled = working || !printer.connected;
    if (byId('ble-disconnect')) byId('ble-disconnect').disabled = working || !printer.connected;
    if (byId('ble-support')) byId('ble-support').textContent = supported ? 'Browser menyediakan Web Bluetooth. Kompatibilitas printer tetap harus diuji.' : 'Web Bluetooth tidak tersedia. Gunakan printer sistem / PDF.';
}
async function run(task) {
    if (working) return;
    working = true; refresh();
    try { await task(); } catch (error) { notify(error instanceof Error ? error.message : 'Proses printer gagal.'); }
    finally { working = false; refresh(); }
}
function fill() {
    if (!form) return;
    for (const key of ['method', 'width', 'service', 'characteristic']) form.elements.namedItem(key).value = prefs[key];
    form.elements.namedItem('autoOpen').checked = prefs.autoOpen;
    if (byId('ble-fields')) byId('ble-fields').hidden = prefs.method !== 'ble';
}
function applyWidth() {
    const paper = byId('print-paper');
    if (!paper) return;
    const explicit = new URL(location.href).searchParams.has('width');
    if (!explicit && prefs.width !== 'template') paper.style.width = `${prefs.width}mm`;
    else if (form) paper.style.width = `${prefs.width === 'template' ? paper.dataset.width : prefs.width}mm`;
    if (byId('paper-label')) byId('paper-label').textContent = `Lebar nota: ${paper.style.width || paper.dataset.width + 'mm'}`;
}
if (form) {
    fill();
    form.elements.namedItem('method').addEventListener('change', () => { byId('ble-fields').hidden = form.elements.namedItem('method').value !== 'ble'; });
    form.addEventListener('submit', event => {
        event.preventDefault();
        void run(async () => {
            const data = new FormData(form);
            prefs = savePreferences({ ...Object.fromEntries(data), autoOpen: data.has('autoOpen') });
            printer.disconnect(); fill(); applyWidth(); notify('Preferensi printer perangkat ini tersimpan.');
        });
    });
    byId('printer-reset')?.addEventListener('click', () => void run(async () => {
        prefs = savePreferences(defaults); printer.disconnect(); fill(); applyWidth(); notify('Preferensi printer dikembalikan ke default.');
    }));
}
byId('system-print')?.addEventListener('click', () => window.print());
byId('ble-connect')?.addEventListener('click', () => void run(() => printer.connect(prefs)));
byId('ble-disconnect')?.addEventListener('click', () => { printer.disconnect(); refresh(); });
byId('ble-print')?.addEventListener('click', () => void run(async () => {
    const text = [...document.querySelectorAll('[data-print-text]')].map(el => el.textContent.trim()).join('\n');
    if (!text) throw new Error('Tidak ada isi nota.');
    await printer.print(text, byId('print-paper')?.dataset.alignment || 'left');
}));
window.addEventListener('pagehide', () => printer.disconnect());
// Device disconnection can occur outside a button handler.
const observer = status ? new MutationObserver(refresh) : null;
if (status) observer.observe(status, { childList: true, characterData: true, subtree: true });
applyWidth(); refresh();
