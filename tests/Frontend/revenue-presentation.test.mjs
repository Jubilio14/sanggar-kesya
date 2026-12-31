import test from 'node:test';
import assert from 'node:assert/strict';
import { buildRevenueBuckets, reportPresets, reportDateError, revenueScale, paymentShare, formatReportDate, paymentKind } from '../../resources/js/lib/revenuePresentation.ts';

test('quick periods use server WIB dates and handle the previous year', () => {
    const periods = reportPresets({ from: '2026-01-03', to: '2026-01-03', method: 'all' });
    assert.deepEqual(periods[0], { label: 'Hari ini', from: '2026-01-03', to: '2026-01-03' });
    assert.deepEqual(periods[2], { label: 'Bulan ini', from: '2026-01-01', to: '2026-01-03' });
    assert.deepEqual(periods[1], { label: '7 hari terakhir', from: '2025-12-28', to: '2026-01-03' });
    assert.deepEqual(periods[3], { label: 'Bulan lalu', from: '2025-12-01', to: '2025-12-31' });
    assert.equal(formatReportDate('2026-12-19'), '19 Des 2026');
});
test('daily graph fills zero dates and includes negative refunds', () => {
    const { buckets, label } = buildRevenueBuckets('2026-12-15', '2026-12-17', [
        { date: '2026-12-15', received: 100000, refunded: 0, net: 100000 },
        { date: '2026-12-16', received: 0, refunded: 100000, net: -100000 },
    ]);
    assert.equal(label, 'Per hari');
    assert.deepEqual(buckets.map(b => b.net), [100000, -100000, 0]);
});
test('long periods aggregate all dates into bounded, calendar-accurate buckets', () => {
    const days = [
        { date: '2026-01-15', received: 20000, refunded: 0, net: 20000 },
        { date: '2026-02-01', received: 10000, refunded: 5000, net: 5000 },
        { date: '2026-12-30', received: 0, refunded: 8000, net: -8000 },
    ];
    const monthly = buildRevenueBuckets('2026-01-15', '2026-12-30', days);
    assert.equal(monthly.label, 'Per bulan kalender');
    assert.equal(monthly.buckets.length, 12);
    assert.equal(monthly.buckets[0].to, '2026-01-31');
    assert.equal(monthly.buckets.at(-1).to, '2026-12-30');
    assert.equal(monthly.buckets.reduce((sum, b) => sum + b.net, 0), 17000);
    const weekly = buildRevenueBuckets('2026-01-15', '2026-02-14', days);
    assert.equal(weekly.label, 'Per 7 hari');
    assert.equal(weekly.buckets.length, 5);
    assert.equal(weekly.buckets.reduce((sum, b) => sum + b.net, 0), 25000);
});
test('axis includes zero and correctly plots refund-only and empty periods', () => {
    for (const values of [[-100000, 0], [40000, 10000], [-90000, 120000], [0]]) {
        const scale = revenueScale(values);
        assert.ok(scale.min <= Math.min(0, ...values));
        assert.ok(scale.max >= Math.max(0, ...values));
        assert.ok(scale.max > scale.min);
        assert.equal(scale.position(scale.max), 0);
        assert.equal(scale.position(scale.min), 100);
        assert.ok(scale.ticks.includes(0));
    }
    assert.equal(paymentShare(0, 0), 0);
    assert.equal(paymentShare(40000, 50000), 80);
    assert.equal(paymentShare(0, 200), 0);
});
test('date ranges reject invalid or oversized reports', () => {
    assert.ok(reportDateError('', '2026-01-01'));
    assert.ok(reportDateError('2026-01-02', '2026-01-01'));
    assert.ok(reportDateError('2025-01-01', '2026-12-31'));
    assert.equal(reportDateError('2026-01-01', '2026-12-31'), '');
});

test('full checkout payments are labelled Lunas without relabelling adjustments as instalments', () => {
    assert.equal(paymentKind('initial', 'Pelunasan awal'), 'Lunas');
    assert.equal(paymentKind('additional', ''), 'Pembayaran tambahan');
    assert.equal(paymentKind('refund', ''), 'Refund koreksi');
    assert.equal(paymentKind('cancellation_refund', ''), 'Refund pembatalan (lama)');
    assert.equal(paymentKind('late_fee', ''), 'Denda');
});
