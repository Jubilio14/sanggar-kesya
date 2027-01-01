import test from 'node:test';
import assert from 'node:assert/strict';
import { cartItemSubtotal, effectiveDailyRate, effectiveLineRate, MAX_CART_QUANTITY, MAX_ITEM_NOTES, parseCartItemDraft } from '../../resources/js/lib/rentalPos.ts';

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
test('subtotal uses quantity and effective unit price, independent of rental duration', () => {
    assert.equal(cartItemSubtotal(3, effectiveDailyRate({ daily_rate_override: null }, 40000)), 120000);
    assert.equal(cartItemSubtotal(2, effectiveDailyRate({ daily_rate_override: 25000 }, 40000)), 50000);
    assert.equal(cartItemSubtotal(2, null), null);
    assert.equal(cartItemSubtotal(0, 40000), null);
    assert.equal(cartItemSubtotal(2, Number.MAX_SAFE_INTEGER), null);
});

test('temporary price precedence and negotiated three-day rental', () => {
    assert.equal(cartItemSubtotal(10, effectiveLineRate({daily_rate_override:null}, 10000)), 100000);
    assert.equal(effectiveLineRate({daily_rate_override:20000}, 10000), 20000);
    assert.equal(effectiveLineRate({daily_rate_override:20000, unit_price_override:8000}, 10000), 8000);
    assert.deepEqual(parseCartItemDraft(10, '  Kelas 10B  ', '10000'), {quantity:10, notes:'Kelas 10B', unit_price_override:10000});
    assert.equal(parseCartItemDraft(10, '', '-1'), null);
    assert.equal(parseCartItemDraft(10, '', '1.5'), null);
    assert.deepEqual(parseCartItemDraft(1, '', ''), {quantity:1, notes:'', unit_price_override:null});
});
