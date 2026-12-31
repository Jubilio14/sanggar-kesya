import test from 'node:test';
import assert from 'node:assert/strict';
import { formatCustomerRentalDate, formatCustomerHistoryDate, shortRentalCode, customerHistoryAction, customerHistoryChanges } from '../../resources/js/lib/customerPresentation.ts';

test('customer rental dates are formatted without shifting calendar days', () => {
    assert.equal(formatCustomerRentalDate('2026-12-19'), '19 Des 2026');
    assert.equal(formatCustomerRentalDate('invalid'), '—');
    assert.match(formatCustomerHistoryDate('2026-12-19T20:30:00Z'), /20 Des 2026/);
    assert.equal(formatCustomerHistoryDate(null), '—');
});

test('rental code is shortened only for display', () => {
    const ulid = '01MA4R2MW7XKBVMHS5GMVVSVRM';
    assert.equal(shortRentalCode(ulid), '#…' + ulid.slice(-10));
    assert.equal(shortRentalCode('ABC'), '#ABC');
});

test('history shows changes only and preserves false and literal before-after values', () => {
    assert.deepEqual(customerHistoryChanges({
        before: { name: 'Ayu', is_active: true, notes: '<b>catatan</b>' },
        after: { name: 'Ayu', is_active: false, notes: null },
    }), [
        { key: 'notes', label: 'Catatan', before: '<b>catatan</b>', after: '—' },
        { key: 'is_active', label: 'Status', before: 'Aktif', after: 'Nonaktif' },
    ]);
    assert.equal(customerHistoryAction('deactivated'), 'Pelanggan dinonaktifkan');
    assert.equal(customerHistoryAction('toString'), 'toString');
});
