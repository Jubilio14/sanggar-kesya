export type Product = { ulid: string; name: string; daily_rate_override: number | null; image_url: string | null };
export const effectiveDailyRate = (product: Pick<Product, 'daily_rate_override'>, defaultRate: number | null) => product.daily_rate_override ?? defaultRate;
export type Affiliation = { institution_ulid?: string | null; institution_name?: string | null; institution_group_ulid?: string | null; institution_group_name?: string | null };
export type InstitutionGroup = { ulid: string; name: string; is_active: boolean };
export type Institution = InstitutionGroup & { groups: InstitutionGroup[] };
export const institutionLabel = (a: Affiliation | null | undefined) => [a?.institution_name, a?.institution_group_name].filter(Boolean).join(' · ');
export const affiliationPayload = (a: Affiliation) => ({ institution_ulid: a.institution_ulid ?? null, institution_group_ulid: a.institution_group_ulid ?? null });
export const pickAffiliation = (a: Affiliation | null | undefined): Affiliation => ({ ...affiliationPayload(a ?? {}), institution_name: a?.institution_name ?? null, institution_group_name: a?.institution_group_name ?? null });
export type Customer = Affiliation & { ulid: string; name: string; phone: string };
export type PaymentMethod = { code: string; name: string };
export type LateFeePolicy = { late_fee_enabled: boolean; late_fee_mode: 'transaction' | 'item'; late_fee_rate: number; revision: number };
export type RentalPolicy = LateFeePolicy & { daily_rate: number | null };
export type CartLine = Product & { key: string; quantity: number; notes: string; unavailable?: boolean; unit_price_override?: number | null };
export const MAX_CART_QUANTITY = 1000000;
export const MAX_CART_LINES = 100;
export const MAX_ITEM_NOTES = 500;
export type CartItemDraft = Pick<CartLine, 'quantity' | 'notes' | 'unit_price_override'>;

export function parseCartItemDraft(quantity: number | string, notes: string, override?: number | string | null): CartItemDraft | null {
    if (typeof quantity === 'string' && !/^\d+$/.test(quantity.trim())) return null;
    const value = Number(quantity);
    const price = override === undefined || override === null || override === '' ? null : Number(override);
    if (price !== null && !validUnitPrice(price)) return null;
    return Number.isSafeInteger(value) && value >= 1 && value <= MAX_CART_QUANTITY && notes.length <= MAX_ITEM_NOTES
        ? { quantity: value, notes: notes.trim(), ...(override !== undefined ? { unit_price_override: price } : {}) }
        : null;
}

export const validUnitPrice = (price: number | null): price is number => price !== null && Number.isSafeInteger(price) && price >= 1 && price <= 1e9;
export const effectiveLineRate = (line: Pick<CartLine, 'daily_rate_override' | 'unit_price_override'>, rate: number | null) => line.unit_price_override ?? effectiveDailyRate(line, rate);
export function cartItemSubtotal(quantity: number, dailyRate: number | null): number | null {
    if (dailyRate === null || !Number.isSafeInteger(quantity) || quantity < 1 || quantity > MAX_CART_QUANTITY
        || !Number.isSafeInteger(dailyRate) || dailyRate < 0) return null;
    const amount = quantity * dailyRate;
    return Number.isSafeInteger(amount) ? amount : null;
}

export type PaymentMode = 'full' | 'dp' | 'unpaid';
export type PaymentState = { paid_amount: number; balance_due: number; payment_status: 'paid' | 'partial' | 'unpaid' | 'cancelled' };
export const paymentStatusLabel = (status: string) => ({ paid: 'Lunas', partial: 'DP', unpaid: 'Belum lunas', cancelled: 'Dibatalkan' }[status] ?? status);
export function paymentQuote(total: number, mode: PaymentMode, dp: number) {
    if (total === 0) return { mode: 'full' as const, paid: 0, balance: 0, valid: true };
    const valid = Number.isSafeInteger(total) && total > 0 && (mode !== 'dp' || (Number.isSafeInteger(dp) && dp > 0 && dp < total));
    const paid = mode === 'full' ? total : mode === 'dp' && valid ? dp : 0;
    return { mode, paid, balance: total - paid, valid };
}
export function cashQuote(amount: number, tendered: number | string | null) {
    const tender = Number(tendered);
    const valid = Number.isSafeInteger(amount) && amount > 0 && Number.isSafeInteger(tender) && tender >= amount && tender <= 1e12;
    return { valid, change: valid ? tender - amount : 0 };
}
export const correctionPaidAmount = (oldTotal: number, oldPaid: number, newTotal: number) => oldPaid === oldTotal ? newTotal : Math.min(oldPaid, newTotal);
export type RentalPayload = {
    request_id: string; customer_ulid: string; pricing_mode: 'unit'; transaction_rate: number | null; picked_up_by_name: string; institution_ulid: string | null; institution_group_ulid: string | null; pickup_date: string; due_date: string;
    items: { product_ulid: string; quantity: number; notes: string | null; expected_unit_price: number; unit_price_override: number | null }[];
    discount: number; discount_reason: string | null; payment_method: string | null; notes: string | null;
    payment_mode?: PaymentMode; dp_amount?: number; cash_tendered?: number | null;
    expected_subtotal: number; expected_policy_revision: number;
};
export type RentalResult = PaymentState & {
    initial_cash_tendered: number | null; initial_cash_change: number | null;
    ulid: string; receipt_number: string; status: string; customer_snapshot: Customer; pickup_date: string; due_date: string; subtotal: number;
    picked_up_by_name?: string | null; returned_by_name?: string | null; pricing_mode: 'fixed' | 'daily' | 'unit'; billable_days: number;
    discount: number; total_amount: number; payment_method_snapshot: PaymentMethod | null;
    late_fee_snapshot: LateFeePolicy | null;
    daily_rate: number | null;
    items: { ulid: string; notes: string | null; product_snapshot: { name: string; ulid: string }; quantity: number; unit_price: number; line_total: number }[];
};
export const rupiah = (value: number) => `Rp${value.toLocaleString('id-ID')}`;
export function durationDays(pickup: string, due: string): number {
    return (Date.parse(`${due}T00:00:00Z`) - Date.parse(`${pickup}T00:00:00Z`)) / 86400000;
}
export function requestId(): string {
    // getRandomValues works on modern browsers even in local HTTP development.
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
