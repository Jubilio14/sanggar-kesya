export type Product = { ulid: string; name: string; rental_price: number; available_quantity: number };
export type Customer = { ulid: string; name: string; phone: string };
export type PaymentMethod = { code: string; name: string };
export type LateFeePolicy = { late_fee_enabled: boolean; late_fee_mode: 'transaction' | 'item'; late_fee_rate: number; revision: number };
export type CartLine = Product & { quantity: number };
export type RentalPayload = {
    request_id: string; customer_ulid: string; pickup_date: string; due_date: string;
    items: { product_ulid: string; quantity: number }[];
    discount: number; discount_reason: string | null; payment_method: string | null; notes: string | null;
    expected_subtotal: number; expected_policy_revision: number;
};
export type RentalResult = {
    ulid: string; status: string; customer_snapshot: Customer; pickup_date: string; due_date: string; subtotal: number;
    pricing_mode: 'fixed' | 'daily'; billable_days: number;
    discount: number; total_amount: number; payment_method_snapshot: PaymentMethod | null;
    late_fee_snapshot: LateFeePolicy | null;
    items: { product_snapshot: { name: string; ulid: string }; quantity: number; unit_price: number; line_total: number }[];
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
