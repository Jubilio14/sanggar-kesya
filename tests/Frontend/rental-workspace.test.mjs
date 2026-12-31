import test from 'node:test';
import assert from 'node:assert/strict';
import { isReturnsView, rentalDetailUrl, rentalListUrl, rentalActionUrl, formatRentalDate } from '../../resources/js/lib/rentalManagement.ts';

test('active filter on history does not activate return tab; legacy active URLs still work', () => {
    assert.equal(isReturnsView('/pos/rentals?status=active'), true);
    assert.equal(isReturnsView('/pos/rentals?view=history&status=active'), false);
    assert.equal(isReturnsView('/pos/rentals?view=returns'), true);
});
test('opening and closing transaction overlays preserves list filters but not overlay pagination', () => {
    const list = '/pos/rentals?view=history&status=active&search=Haka&page=2&per_page=25';
    const detail = rentalDetailUrl(list, '01ABC', 'detail');
    assert.equal(detail, list + '&detail=01ABC&mode=detail');
    assert.equal(rentalListUrl(detail + '&payments_page=2&histories_per_page=10'), list);
    assert.equal(rentalDetailUrl(detail + '&histories_page=2', '01XYZ', 'return'), list + '&detail=01XYZ&mode=return');
});
test('mutation context has distinct keys and only known workspace paths', () => {
    const endpoint = '/pos/rentals/01ABC/return';
    assert.equal(rentalActionUrl(endpoint, '/pos/rentals?view=returns&status=active&detail=01ABC&page=2'), endpoint + '?workspace=rentals&list_view=returns&list_status=active&list_page=2');
    assert.equal(rentalActionUrl(endpoint, '/pos/monitoring?period=overdue&search=Haka'), endpoint + '?workspace=monitoring&list_search=Haka&list_period=overdue');
    assert.equal(rentalActionUrl(endpoint, '/pos/rentals/01ABC'), endpoint);
    assert.equal(rentalActionUrl(endpoint, '/admin/customers'), endpoint);
});
test('date-only values keep their calendar date without timezone shifts', () => {
    assert.equal(formatRentalDate('2026-12-31'), '31 Des 2026');
    assert.equal(formatRentalDate(null), '—');
});

test('admin history maintains its own URL and mutation context', () => {
    const list = '/admin/rentals?view=history&status=active&search=Haka&page=2&per_page=25';
    const detail = rentalDetailUrl(list, '01ABC', 'detail');
    assert.equal(detail, list + '&detail=01ABC&mode=detail');
    assert.equal(rentalListUrl(detail + '&payments_page=2'), list);
    assert.equal(rentalActionUrl('/pos/rentals/01ABC/return', detail), '/pos/rentals/01ABC/return?workspace=admin-rentals&list_view=history&list_status=active&list_search=Haka&list_page=2&list_per_page=25');
});
