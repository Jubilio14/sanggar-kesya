export type RevenueFilters = { from: string; to: string; method: string };
export type RevenueTotals = { received: number; refunded: number; net: number };
export type RevenueSummary = RevenueTotals & { movements: number; initial: number; deposit: number; settlement: number; additional: number; late_fee: number; rentals: number; imported: number };
export type RevenueDay = RevenueTotals & { date: string };
export type RevenueBucket = RevenueTotals & { from: string; to: string };
export type RevenueBreakdown = RevenueTotals & { method: string; name: string; is_active: boolean | null; movements: number };
export type RevenueMovement = { ulid: string; rental_ulid: string; receipt_number: string; customer: string; kind: string; kind_label: string; method_name: string; amount: number; imported: boolean; occurred_at: string };

const DAY = 86400000;
const dateFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const shortDateFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', timeZone: 'UTC' });
const compactNumber = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });
const dateValue = (date: string) => /^\d{4}-\d{2}-\d{2}$/.test(date) ? Date.parse(date + 'T00:00:00Z') : NaN;
const isoDate = (value: number) => new Date(value).toISOString().slice(0, 10);
export const formatReportDate = (date: string) => Number.isFinite(dateValue(date)) ? dateFormat.format(new Date(dateValue(date))) : '—';
export const formatShortReportDate = (date: string) => Number.isFinite(dateValue(date)) ? shortDateFormat.format(new Date(dateValue(date))) : '—';
export function formatReportRange(from: string, to: string): string {
    return from === to ? formatReportDate(from) : formatReportDate(from) + ' – ' + formatReportDate(to);
}
export function reportDateError(from: string, to: string): string {
    const start = dateValue(from), end = dateValue(to);
    if (!Number.isFinite(start) || !Number.isFinite(end)) return 'Isi kedua tanggal.';
    if (start > end) return 'Tanggal akhir tidak boleh sebelum tanggal awal.';
    if ((end - start) / DAY > 365) return 'Periode maksimal 366 hari kalender.';
    return '';
}

export function reportPresets(defaults: RevenueFilters) {
    // The server provides today's WIB date; never use the visitor's local timezone.
    const today = dateValue(defaults.to);
    if (!Number.isFinite(today)) return [];
    const current = new Date(today);
    const monthStart = Date.UTC(current.getUTCFullYear(), current.getUTCMonth(), 1);
    const lastMonthEnd = monthStart - DAY;
    const previous = new Date(lastMonthEnd);
    const lastMonthStart = Date.UTC(previous.getUTCFullYear(), previous.getUTCMonth(), 1);
    return [
        { label: 'Hari ini', from: defaults.to, to: defaults.to },
        { label: '7 hari terakhir', from: isoDate(today - 6 * DAY), to: defaults.to },
        { label: 'Bulan ini', from: isoDate(monthStart), to: defaults.to },
        { label: 'Bulan lalu', from: isoDate(lastMonthStart), to: isoDate(lastMonthEnd) },
    ];
}

export function buildRevenueBuckets(from: string, to: string, days: RevenueDay[]) {
    if (reportDateError(from, to)) return { buckets: [] as RevenueBucket[], label: 'Per hari' };
    const start = dateValue(from), end = dateValue(to);
    const count = (end - start) / DAY + 1;
    const size = count <= 14 ? 1 : count <= 92 ? 7 : 0;
    const lookup = new Map(days.map(day => [day.date, day]));
    const buckets: RevenueBucket[] = [];
    for (let day = start; day <= end;) {
        const current = new Date(day);
        const nextMonth = Date.UTC(current.getUTCFullYear(), current.getUTCMonth() + 1, 1);
        const last = Math.min(end, size ? day + (size - 1) * DAY : nextMonth - DAY);
        const bucket: RevenueBucket = { from: isoDate(day), to: isoDate(last), received: 0, refunded: 0, net: 0 };
        for (let point = day; point <= last; point += DAY) {
            const data = lookup.get(isoDate(point));
            if (data) {
                bucket.received += data.received;
                bucket.refunded += data.refunded;
                bucket.net += data.net;
            }
        }
        buckets.push(bucket);
        day = last + DAY;
    }
    return { buckets, label: size === 1 ? 'Per hari' : size === 7 ? 'Per 7 hari' : 'Per bulan kalender' };
}

export function revenueScale(values: number[]) {
    const low = Math.min(0, ...values), high = Math.max(0, ...values);
    const rough = Math.max(1, (high - low) / 4);
    const unit = 10 ** Math.floor(Math.log10(rough));
    const step = ([1, 2, 5, 10].find(n => n * unit >= rough) ?? 10) * unit;
    const min = Math.floor(low / step) * step;
    const max = Math.max(min + step, Math.ceil(high / step) * step);
    const ticks = Array.from({ length: Math.round((max - min) / step) + 1 }, (_, i) => max - i * step);
    const position = (value: number) => (max - value) / (max - min) * 100;
    return { min, max, ticks, position };
}

export const compactRupiah = (value: number) => (value < 0 ? '−' : '') + 'Rp' + compactNumber.format(Math.abs(value));
export const paymentShare = (received: number, total: number) => total > 0 ? Math.max(0, Math.min(100, received / total * 100)) : 0;
export function paymentKind(kind: string, fallback: string): string {
    switch (kind) {
        case 'initial': return 'Lunas';
        case 'deposit': return 'DP';
        case 'settlement': return 'Pelunasan';
        case 'additional': return 'Pembayaran tambahan';
        case 'late_fee': return 'Denda';
        case 'refund': return 'Refund koreksi';
        case 'cancellation_refund': return 'Refund pembatalan (lama)';
        default: return fallback;
    }
}
