import test from 'node:test';
import assert from 'node:assert/strict';
import { pageNumbers, pageUrl } from '../../resources/js/lib/pagination.ts';

test('pagination numbers stay compact and retain the current page', () => {
    assert.deepEqual(pageNumbers(1, 1), [1]);
    assert.deepEqual(pageNumbers(1, 5), [1, 2, 'gap-5', 5]);
    assert.deepEqual(pageNumbers(6, 12), [1, 'gap-5', 5, 6, 7, 'gap-12', 12]);
    assert.deepEqual(pageNumbers(12, 12), [1, 'gap-11', 11, 12]);
});
test('changing page keeps search and selected status', () => {
    const result = new URL(pageUrl('/admin/catalog?search=kebaya+merah&status=active', 3, 50), 'https://kesya.test');
    assert.equal(result.pathname, '/admin/catalog');
    assert.equal(result.searchParams.get('search'), 'kebaya merah');
    assert.equal(result.searchParams.get('status'), 'active');
    assert.equal(result.searchParams.get('page'), '3');
    assert.equal(result.searchParams.get('per_page'), '50');
});
test('detail pagination changes only its own page and size keys', () => {
    const result = new URL(pageUrl('/admin/customers/01?history_page=3&history_per_page=10&rental_page=2&rental_per_page=25', 1, 50, 'rental_page'), 'https://kesya.test');
    assert.equal(result.searchParams.get('history_page'), '3');
    assert.equal(result.searchParams.get('history_per_page'), '10');
    assert.equal(result.searchParams.get('rental_page'), '1');
    assert.equal(result.searchParams.get('rental_per_page'), '50');
});
