import type { RentalResult, Customer } from '@/lib/rentalPos';
export type RentalSummary = { ulid: string; customer_snapshot: Customer; status: string; total_amount: number; pickup_date: string; due_date: string; created_at: string };
export type ManagedRental = RentalResult & RentalSummary & { revision: number; discount_reason: string | null; notes: string | null; paid_at: string | null };
export type HistoryEntry = { id: number; action: string; actor: { name: string; username: string }; before: Record<string, unknown> | null; after: Record<string, unknown> | null; reason: string | null; created_at: string };
export type Pagination<T> = { data: T[]; total: number; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
export const statusLabel = (status: string) => ({ active: 'Aktif', cancelled: 'Dibatalkan', completed: 'Selesai' }[status] ?? status);

export type RentalPaymentEntry = { ulid: string; kind: string; amount: number; reason: string; imported: boolean; actor_snapshot: { name: string; username: string }; payment_method_snapshot: { name: string } | null; created_at: string };
export type PaymentSummary = { received: number; refunded: number; net: number };
