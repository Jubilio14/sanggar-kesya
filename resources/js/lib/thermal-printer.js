// Device preferences only: never persist receipt/customer data or printer credentials.
export const preferenceKey = 'kesya.printer.v1';
export const defaults = { method: 'browser', width: 'template', autoOpen: false, service: '', characteristic: '' };
const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
export function normalizePreferences(value = {}) {
    const v = value && typeof value === 'object' ? value : {};
    const uuid = s => typeof s === 'string' && uuidPattern.test(s.trim()) ? s.trim().toLowerCase() : '';
    return { method: v.method === 'ble' ? 'ble' : 'browser', width: ['58', '80'].includes(v.width) ? v.width : 'template', autoOpen: v.autoOpen === true, service: uuid(v.service), characteristic: uuid(v.characteristic) };
}
export function loadPreferences() {
    try { return normalizePreferences(JSON.parse(localStorage.getItem(preferenceKey) || '{}')); }
    catch { return { ...defaults }; }
}
export function savePreferences(value) {
    const next = normalizePreferences(value);
    if (next.method === 'ble' && (!next.service || !next.characteristic)) throw new Error('Isi UUID service dan characteristic BLE (36 karakter) sesuai dokumentasi printer.');
    localStorage.setItem(preferenceKey, JSON.stringify(next));
    return next;
}
export function bluetoothSupported() { return globalThis.isSecureContext === true && typeof navigator !== 'undefined' && !!navigator.bluetooth; }
// Plain ASCII ESC/POS fallback; reject unsupported characters instead of silently corrupting names.
export function encodeReceipt(text, alignment = 'left') {
    const safe = String(text).replace(/\r\n?/g, '\n').replace(/×/g, 'x').replace(/[–—]/g, '-').replace(/[‘’]/g, "'").replace(/[“”]/g, '"').replace(/\u00a0/g, ' ');
    if (/[^\x20-\x7e\n]/.test(safe)) throw new Error('Nota mengandung karakter yang belum didukung mode BLE teks. Gunakan Cetak / PDF agar isi tetap utuh.');
    const bytes = new TextEncoder().encode(safe + '\n\n\n');
    if (bytes.length > 65536) throw new Error('Nota terlalu panjang untuk mode BLE teks. Gunakan Cetak / PDF.');
    return Uint8Array.from([0x1b, 0x40, 0x1b, 0x61, alignment === 'center' ? 1 : 0, ...bytes]);
}
export class BlePrinter {
    device = null;
    characteristic = null;
    busy = false;
    onStatus;
    constructor(onStatus = () => {}) { this.onStatus = onStatus; }
    get connected() { return !!this.device?.gatt?.connected && !!this.characteristic; }
    disconnect() {
        this.characteristic = null;
        if (this.device?.gatt?.connected) this.device.gatt.disconnect();
        this.device = null;
        this.onStatus('Printer belum terhubung.');
    }
    async connect(prefs) {
        if (this.busy) throw new Error('Proses printer masih berjalan.');
        if (!bluetoothSupported()) throw new Error('Web Bluetooth tidak tersedia. Gunakan printer sistem / PDF.');
        if (!prefs.service || !prefs.characteristic) throw new Error('Atur UUID BLE pada Pengaturan Printer terlebih dahulu.');
        this.disconnect();
        this.busy = true;
        try {
            // Chooser must be initiated by an explicit user gesture. No automatic discovery/printing.
            const device = await navigator.bluetooth.requestDevice({ filters: [{ services: [prefs.service] }], optionalServices: [prefs.service] });
            this.device = device;
            device.addEventListener('gattserverdisconnected', () => {
                if (this.device === device) { this.characteristic = null; this.onStatus('Printer terputus. Hubungkan kembali jika diperlukan.'); }
            });
            const server = await device.gatt.connect();
            const service = await server.getPrimaryService(prefs.service);
            const characteristic = await service.getCharacteristic(prefs.characteristic);
            if (!characteristic.properties.write && !characteristic.properties.writeWithoutResponse) throw new Error('Characteristic printer tidak mendukung penulisan.');
            this.characteristic = characteristic;
            this.onStatus(`Terhubung: ${device.name || 'Printer BLE'}`);
        } catch (error) { this.disconnect(); throw error; }
        finally { this.busy = false; }
    }
    async print(text, alignment) {
        if (this.busy || !this.connected) throw new Error('Hubungkan printer terlebih dahulu atau tunggu proses sebelumnya.');
        const bytes = encodeReceipt(text, alignment);
        const target = this.characteristic;
        this.busy = true;
        try {
            // Conservative 20-byte chunks; no automatic retries after partial writes.
            for (let i = 0; i < bytes.length; i += 20) {
                if (!this.connected) throw new Error('Printer terputus.');
                const chunk = bytes.slice(i, i + 20);
                if (target.properties.write) await target.writeValueWithResponse(chunk);
                else { await target.writeValueWithoutResponse(chunk); await new Promise(resolve => setTimeout(resolve, 35)); }
            }
            this.onStatus('Data dikirim. Periksa hasil fisik printer; status cetak tidak dapat dipastikan dari browser.');
        } catch { throw new Error('Pengiriman terhenti; sebagian nota mungkin tercetak. Periksa printer sebelum mencoba ulang.'); }
        finally { this.busy = false; }
    }
}
