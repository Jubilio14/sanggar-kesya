import test from 'node:test';
import assert from 'node:assert/strict';
import { BlePrinter, defaults, encodeReceipt, normalizePreferences, savePreferences, loadPreferences, preferenceKey } from '../../resources/js/lib/thermal-printer.js';

const service = '0000ffe0-0000-1000-8000-00805f9b34fb';
const characteristic = '0000ffe1-0000-1000-8000-00805f9b34fb';

test('preferences are validated and no transaction content is stored', () => {
    const storage = new Map();
    globalThis.localStorage = { getItem: k => storage.get(k), setItem: (k,v) => storage.set(k,v) };
    assert.deepEqual(normalizePreferences(null), defaults);
    assert.deepEqual(normalizePreferences({width: '90', autoOpen: 'true', method: 'bad'}), defaults);
    assert.throws(() => savePreferences({method:'ble'}), /UUID/);
    const settings = savePreferences({method:'ble',width:'80',service,characteristic,autoOpen:true,customer:'private'});
    assert.deepEqual(loadPreferences(), settings);
    assert.equal(JSON.parse(storage.get(preferenceKey)).customer, undefined);
    delete globalThis.localStorage;
});

test('ESC/POS bytes contain only intended control commands and ASCII text', () => {
    const bytes = encodeReceipt('Kebaya × 2 — Rp100.000', 'center');
    assert.deepEqual([...bytes.slice(0,5)], [27,64,27,97,1]);
    assert.equal(new TextDecoder().decode(bytes.slice(5)), 'Kebaya x 2 - Rp100.000\n\n\n');
    assert.throws(() => encodeReceipt('A\x1b@'), /karakter/);
    assert.throws(() => encodeReceipt('漢字'), /karakter/);
    assert.throws(() => encodeReceipt('a'.repeat(65537)), /panjang/);
});

test('BLE sends sequential chunks and does not retry an interrupted print', async () => {
    const p = new BlePrinter();
    const chunks = [];
    p.device = {gatt:{connected:true}};
    p.characteristic = {properties:{write:true}, async writeValueWithResponse(chunk) { chunks.push([...chunk]); }};
    await p.print('a'.repeat(65), 'left');
    assert.equal(chunks.length, 4);
    assert.ok(chunks.every(chunk => chunk.length <= 20));
    assert.deepEqual(chunks.flat(), [...encodeReceipt('a'.repeat(65))]);
    let attempts = 0;
    p.characteristic.writeValueWithResponse = async () => { attempts++; throw new Error('offline'); };
    await assert.rejects(p.print('a'.repeat(65)), /sebagian nota/);
    assert.equal(attempts, 1);
    assert.equal(p.busy, false);
});

test('disconnected printer refuses print', async () => {
    await assert.rejects(new BlePrinter().print('Test'), /Hubungkan/);
});

test('BLE connection selects only configured service and writable characteristic', async () => {
    const oldNavigator = Object.getOwnPropertyDescriptor(globalThis, 'navigator');
    const oldSecure = Object.getOwnPropertyDescriptor(globalThis, 'isSecureContext');
    const char = {properties:{write:true}};
    let chooserOptions;
    const device = {name:'Mock printer', addEventListener() {}, gatt:{connected:false, async connect() { this.connected = true; return this; }, disconnect() { this.connected = false; }, async getPrimaryService(id) { assert.equal(id,service); return {async getCharacteristic(id) { assert.equal(id,characteristic); return char; }}; }}};
    Object.defineProperty(globalThis,'navigator',{configurable:true,value:{bluetooth:{async requestDevice(opts) { chooserOptions=opts; return device; }}}});
    Object.defineProperty(globalThis,'isSecureContext',{configurable:true,value:true});
    try {
        const p = new BlePrinter();
        await p.connect({service,characteristic});
        assert.deepEqual(chooserOptions.filters,[{services:[service]}]);
        assert.equal(p.connected,true);
        p.disconnect();
        assert.equal(p.connected,false);
    } finally {
        if (oldNavigator) Object.defineProperty(globalThis,'navigator',oldNavigator); else delete globalThis.navigator;
        if (oldSecure) Object.defineProperty(globalThis,'isSecureContext',oldSecure); else delete globalThis.isSecureContext;
    }
});
