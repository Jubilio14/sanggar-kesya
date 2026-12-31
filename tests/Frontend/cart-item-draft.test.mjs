import test from 'node:test';
import assert from 'node:assert/strict';
import { cartItemSubtotal, effectiveDailyRate, MAX_CART_QUANTITY, MAX_ITEM_NOTES, parseCartItemDraft } from '../../resources/js/lib/rentalPos.ts';

test('quantity starts at one, supports direct entry, and notes are optional', () => {
    assert.deepEqual(parseCartItemDraft(1, ''), { quantity: 1, notes: '' });
    assert.deepEqual(parseCartItemDraft('3', '  Maroon, ukuran L  '), { quantity: 3, notes: 'Maroon, ukuran L' });
    assert.deepEqual(parseCartItemDraft(MAX_CART_QUANTITY, 'a'.repeat(MAX_ITEM_NOTES)), { quantity: MAX_CART_QUANTITY, notes: 'a'.repeat(MAX_ITEM_NOTES) });
});
test('invalid quantities and oversized notes cannot be committed', () => {
    for (const quantity of ['', ' ', '1.5', 'abc', '0', 0, -1, 1.5, NaN, Infinity, MAX_CART_QUANTITY + 1]) {
        assert.equal(parseCartItemDraft(quantity, ''), null);
    }
    assert.equal(parseCartItemDraft(1, 'a'.repeat(MAX_ITEM_NOTES + 1)), null);
});
test('subtotal uses quantity, billable days and the current effective item tariff', () => {
    assert.equal(cartItemSubtotal(3, effectiveDailyRate({ daily_rate_override: null }, 40000), 2), 240000);
    assert.equal(cartItemSubtotal(2, effectiveDailyRate({ daily_rate_override: 25000 }, 40000), 3), 150000);
    assert.equal(cartItemSubtotal(2, null, 2), null);
    assert.equal(cartItemSubtotal(2, 40000, 0), null);
    assert.equal(cartItemSubtotal(2, Number.MAX_SAFE_INTEGER, 2), null);
});
