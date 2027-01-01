import type { RentalResult, Customer, PaymentState } from "@/lib/rentalPos";
export type RentalSummary = PaymentState & {
    ulid: string;
    receipt_number: string;
    customer_snapshot: Customer;
    picked_up_by_name?: string | null;
    returned_by_name?: string | null;
    status: string;
    total_amount: number;
    pickup_date: string;
    due_date: string;
    created_at: string;
    returned_at: string | null;
};
export type ManagedRental = RentalResult &
    RentalSummary & {
        revision: number;
        discount_reason: string | null;
        notes: string | null;
        paid_at: string | null;
        returned_at: string | null;
        late_fee_settlement: LateFeeSettlement | null;
    };
export type HistoryEntry = {
    id: number;
    action: string;
    actor: { name: string; username: string };
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    reason: string | null;
    created_at: string;
};
export type Pagination<T> = import("@/lib/pagination").PageMeta & {
    data: T[];
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export const statusLabel = (status: string) =>
    ({ active: "Aktif", cancelled: "Dibatalkan", completed: "Selesai" })[
        status
    ] ?? status;

export type RentalPaymentEntry = {
    cash_tendered: number | null; cash_change: number | null;
    ulid: string;
    kind: string;
    amount: number;
    reason: string | null;
    imported: boolean;
    actor_snapshot: { name: string; username: string };
    payment_method_snapshot: { name: string } | null;
    created_at: string;
};
export type PaymentSummary = {
    received: number;
    refunded: number;
    net: number;
    late_fee_received: number;
};
export type LateFeeQuote = {
    as_of_date: string;
    days: number;
    enabled: boolean;
    mode: "transaction" | "item";
    rate: number;
    units: number;
    assessed: number | null;
    error: string | null;
};
export type LateFeeSettlement = LateFeeQuote & {
    paid: number;
    waived: number;
    waiver_reason: string | null;
    payment_method_snapshot: { name: string } | null;
};

export type RentalDetail = {
    rental: ManagedRental;
    current_daily_rate: number | null;
    return_block_reason: string | null;
    late_fee_quote: LateFeeQuote | null;
    histories: Pagination<HistoryEntry>;
    payment_summary: PaymentSummary;
    payments: Pagination<RentalPaymentEntry>;
    payment_methods: import('@/lib/rentalPos').PaymentMethod[];
};
export type RentalDetailMode = 'detail' | 'return';
export const ADMIN_RENTALS_PATH = '/admin/rentals';
export type RentalListProps = {
    rows: Pagination<RentalSummary>;
    filters: { search: string; status: string; view: 'returns' | 'history' };
    as_of_date: string;
    selected_detail: RentalDetail | null;
    detail_mode: RentalDetailMode;
};

export function isReturnsView(url: string): boolean {
    const query = new URL(url, 'https://local.invalid').searchParams;
    return query.get('view') === 'returns' || (!query.has('view') && query.get('status') === 'active');
}

const listKeys = ['view', 'status', 'search', 'period', 'page', 'per_page'] as const;
export function rentalListUrl(url: string): string {
    const source = new URL(url, 'https://local.invalid');
    const query = new URLSearchParams();
    for (const key of listKeys) if (source.searchParams.has(key)) query.set(key, source.searchParams.get(key)!);
    return source.pathname + (query.size ? '?' + query.toString() : '');
}
export function rentalDetailUrl(url: string, id: string, mode: RentalDetailMode): string {
    const target = new URL(rentalListUrl(url), 'https://local.invalid');
    target.searchParams.set('detail', id);
    target.searchParams.set('mode', mode);
    return target.pathname + target.search;
}
export function rentalActionUrl(endpoint: string, currentUrl: string): string {
    const list = new URL(rentalListUrl(currentUrl), 'https://local.invalid');
    const workspace = list.pathname === '/pos/rentals' ? 'rentals' : list.pathname === '/pos/monitoring' ? 'monitoring' : list.pathname === ADMIN_RENTALS_PATH ? 'admin-rentals' : null;
    if (!workspace) return endpoint;
    const action = new URL(endpoint, 'https://local.invalid');
    action.searchParams.set('workspace', workspace);
    for (const [key, value] of list.searchParams) action.searchParams.set('list_' + key, value);
    return action.pathname + action.search;
}
export function formatRentalDate(value: string | null | undefined): string {
    if (!value) return '—';
    const date = new Date(value + 'T00:00:00Z');
    return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(date);
}
export function formatRentalDateTime(value: string): string {
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(value)) + ' WIB';
}
