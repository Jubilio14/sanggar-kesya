import test from 'node:test';
import assert from 'node:assert/strict';
import { readCatalogView, saveCatalogView } from '../../resources/js/lib/catalogView.ts';

function memoryStorage() {
    const data = new Map();
    return {
        getItem: key => data.get(key) ?? null,
        setItem: (key, value) => data.set(key, value),
        data,
    };
}

test('master catalog defaults to grid and remembers only the selected layout', () => {
    const storage = memoryStorage();
    assert.equal(readCatalogView(() => storage), 'grid');
    saveCatalogView('list', () => storage);
    assert.equal(readCatalogView(() => storage), 'list');
    assert.deepEqual([...storage.data.entries()], [['kesya.catalog.view', 'list']]);
    saveCatalogView('grid', () => storage);
    assert.equal(readCatalogView(() => storage), 'grid');
});

test('invalid preferences and blocked browser storage safely fall back to grid', () => {
    const storage = memoryStorage();
    storage.setItem('kesya.catalog.view', 'invalid');
    assert.equal(readCatalogView(() => storage), 'grid');
    const blocked = () => { throw new Error('storage unavailable'); };
    assert.equal(readCatalogView(blocked), 'grid');
    assert.doesNotThrow(() => saveCatalogView('list', blocked));
});
