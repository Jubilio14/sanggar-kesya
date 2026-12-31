import test from 'node:test';
import assert from 'node:assert/strict';
import { paymentQuote, correctionPaidAmount, paymentStatusLabel } from '../../resources/js/lib/rentalPos.ts';
import { paymentKind } from '../../resources/js/lib/revenuePresentation.ts';

test('checkout quotes distinguish immediate cash from outstanding balance', () => {
    assert.deepEqual(paymentQuote(100000, 'full', 0), { mode: 'full', paid: 100000, balance: 0, valid: true });
    assert.deepEqual(paymentQuote(100000, 'dp', 30000), { mode: 'dp', paid: 30000, balance: 70000, valid: true });
    assert.deepEqual(paymentQuote(100000, 'unpaid', 30000), { mode: 'unpaid', paid: 0, balance: 100000, valid: true });
    assert.deepEqual(paymentQuote(0, 'dp', 10), { mode: 'full', paid: 0, balance: 0, valid: true });
});
test('DP cannot be zero, fractional, equal to total or above total', () => {
    for (const dp of [0, -10, 10.1, 100000, 100001, NaN]) assert.equal(paymentQuote(100000, 'dp', dp).valid, false);
});
test('price correction only changes actual cash when necessary', () => {
    assert.equal(correctionPaidAmount(100000, 30000, 150000), 30000);
    assert.equal(correctionPaidAmount(100000, 30000, 20000), 20000);
    assert.equal(correctionPaidAmount(100000, 100000, 150000), 150000);
    assert.equal(correctionPaidAmount(100000, 0, 150000), 0);
});
test('payment and lifecycle labels remain distinct', () => {
    assert.equal(paymentStatusLabel('paid'), 'Lunas');
    assert.equal(paymentStatusLabel('partial'), 'DP');
    assert.equal(paymentStatusLabel('unpaid'), 'Belum lunas');
    assert.equal(paymentKind('deposit', ''), 'DP');
    assert.equal(paymentKind('settlement', ''), 'Pelunasan');
});

import { cashQuote } from '../../resources/js/lib/rentalPos.ts';
test('cash change uses this payment only, not rental total', () => {
    assert.deepEqual(cashQuote(30000, '50000'), { valid: true, change: 20000 });
    assert.deepEqual(cashQuote(70000, 70000), { valid: true, change: 0 });
    for (const tender of ['', null, 0, 69000, 70000.1, 1e12 + 1]) assert.equal(cashQuote(70000, tender).valid, false);
});
