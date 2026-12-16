import type { Customer } from '@/lib/rentalPos';

export type MonitoringPeriod = 'all' | 'overdue' | 'today' | 'tomorrow' | 'upcoming';
export type MonitoringStats = Record<'active' | 'customers' | 'units' | Exclude<MonitoringPeriod, 'all'>, number>;
export type MonitoringRow = {
    ulid: string;
    customer_snapshot: Customer;
    pickup_date: string;
    due_date: string;
    period: Exclude<MonitoringPeriod, 'all'>;
    late_days: number;
    pickup_pending: boolean;
    units: number;
    items: { name: string; quantity: number }[];
};
export const monitoringLabels: Record<MonitoringPeriod, string> = {
    all: 'Semua aktif', overdue: 'Terlambat', today: 'Jatuh tempo hari ini',
    tomorrow: 'Jatuh tempo besok', upcoming: 'Setelah besok',
};
