import type { HistoryEntry } from '@/lib/rentalManagement';

const rentalDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
});
const auditDate = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta',
});

export function formatCustomerRentalDate(value: string): string {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return '—';
    const date = new Date(value + 'T00:00:00Z');
    return Number.isFinite(date.getTime()) ? rentalDate.format(date) : '—';
}

export function formatCustomerHistoryDate(value: string | null): string {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isFinite(date.getTime()) ? auditDate.format(date) : '—';
}

// Only the display is shortened; navigation always uses the original ULID.
export function shortRentalCode(ulid: string): string {
    return ulid.length > 12 ? '#…' + ulid.slice(-10) : '#' + ulid;
}

const labels = {
    name: 'Nama', phone: 'Nomor HP', address: 'Alamat', notes: 'Catatan', is_active: 'Status',
} as const;
type CustomerField = keyof typeof labels;

const actions: Record<string, string> = {
    created: 'Pelanggan dibuat',
    updated: 'Identitas diperbarui',
    activated: 'Pelanggan diaktifkan',
    deactivated: 'Pelanggan dinonaktifkan',
};
export function customerHistoryAction(action: string): string {
    return Object.hasOwn(actions, action) ? actions[action] : action;
}
function display(key: CustomerField, value: unknown): string {
    if (value === null || value === undefined || value === '') return '—';
    return key === 'is_active' ? (value ? 'Aktif' : 'Nonaktif') : String(value);
}

export function customerHistoryChanges(entry: Pick<HistoryEntry, 'before' | 'after'>) {
    return (Object.keys(labels) as CustomerField[])
        .filter(key => JSON.stringify(entry.before?.[key] ?? null) !== JSON.stringify(entry.after?.[key] ?? null))
        .map(key => ({
            key, label: labels[key],
            before: display(key, entry.before?.[key]),
            after: display(key, entry.after?.[key]),
        }));
}
