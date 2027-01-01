<script setup lang="ts">
import PaymentStatusBadge from "@/components/pos/PaymentStatusBadge.vue";
import { rupiah as paymentRupiah } from "@/lib/rentalPos";
import StickyFilter from '@/components/shared/StickyFilter.vue';
import { followRowDetail } from '@/lib/rowNavigation';
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import FilterSelect from "@/components/shared/FilterSelect.vue";
import PageControls from "@/components/shared/PageControls.vue";
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAutoFilter } from '@/composables/useAutoFilter';
import { index } from '@/routes/pos/monitoring';
import RentalWorkspaceDialog from '@/components/pos/RentalWorkspaceDialog.vue';
import { rentalDetailUrl, rentalListUrl, formatRentalDate, type RentalDetail, type RentalDetailMode } from '@/lib/rentalManagement';
import { monitoringLabels, type MonitoringPeriod, type MonitoringRow, type MonitoringStats } from '@/lib/rentalMonitoring';
import type { Pagination } from '@/lib/rentalManagement';

const props = defineProps<{ rows: Pagination<MonitoringRow>; stats: MonitoringStats; filters: { search: string; period: MonitoringPeriod }; as_of_date: string; selected_detail: RentalDetail | null; detail_mode: RentalDetailMode }>();
const page = usePage();
function detailUrl(row: MonitoringRow) { return rentalDetailUrl(page.url, row.ulid, 'detail'); }
function beforeDetail() { if (filters.value.search.trim() !== props.filters.search || filters.value.period !== props.filters.period) return false; stopPending(); return true; }
function closeDetail() { stopPending(); router.get(rentalListUrl(page.url), {}, { preserveState: true, preserveScroll: true, replace: true }); }
const filters = ref({ ...props.filters });
const stopPending = useAutoFilter(index().url, filters);
const summaryPeriods: MonitoringPeriod[] = ['all', 'overdue', 'today', 'tomorrow'];
// Keep the future-date filter available without a dedicated summary card.
const periods: MonitoringPeriod[] = [...summaryPeriods, 'upcoming'];
const refreshing = ref(false);
function refresh() {
    stopPending();
    router.get(index().url, { ...filters.value, per_page: props.rows.per_page }, { preserveState: true, preserveScroll: true, replace: true, onStart: () => refreshing.value = true, onFinish: () => refreshing.value = false });
}
function count(period: MonitoringPeriod) { return props.stats[period === 'all' ? 'active' : period]; }
function badgeText(row: MonitoringRow) { return row.period === 'overdue' ? `Terlambat ${row.late_days} hari` : monitoringLabels[row.period]; }
function badgeClass(row: MonitoringRow) {
    return row.period === 'overdue' ? 'text-red-700 dark:text-red-400' : row.period === 'today' ? 'text-amber-700 dark:text-amber-400' : 'text-muted-foreground';
}
</script>

<template>
    <Head title="Monitoring Penyewaan" />
    <main class="mx-auto max-w-7xl space-y-5">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div><h1 class="text-xl font-semibold">Monitoring Penyewaan</h1><p class="text-sm text-muted-foreground">Pantau barang yang belum kembali dan jadwal pengembaliannya. Per {{ formatRentalDate(as_of_date) }} (WIB).</p></div>
            <Button variant="outline" :disabled="refreshing" @click="refresh">{{ refreshing ? 'Memuat…' : 'Muat ulang' }}</Button>
        </header>
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <button v-for="period in summaryPeriods" :key="period" type="button" :aria-pressed="filters.period === period" :class="['cursor-pointer rounded-lg border bg-card p-4 text-left hover:bg-muted/50', filters.period === period ? 'border-primary ring-1 ring-primary' : '']" @click="filters.period = period">
                <p class="text-sm text-muted-foreground">{{ monitoringLabels[period] }}</p>
                <p :class="['mt-1 text-2xl font-semibold', period === 'overdue' ? 'text-red-700 dark:text-red-400' : '']">{{ count(period) }}</p>
            </button>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-xs text-muted-foreground">
            <p><strong class="font-semibold text-foreground">{{ stats.customers }}</strong> pelanggan dengan sewa aktif</p>
            <p>Ringkasan seluruh transaksi aktif, tidak mengikuti pencarian.</p>
        </div>
        <StickyFilter>
        <div class="kesya-filter-bar grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,13rem)_auto]">
            <div class="space-y-2"><Label for="monitor-search">Pencarian</Label><Input id="monitor-search" v-model="filters.search" maxlength="100" placeholder="Nama, HP, instansi, barang, no. nota…" /></div>
            <div class="space-y-2"><Label for="monitor-period">Jatuh tempo</Label><FilterSelect id="monitor-period" label="Jatuh tempo" :model-value="filters.period" @update:model-value="filters.period = $event as MonitoringPeriod" :options="periods.map(p => ({ value: p, label: monitoringLabels[p] }))" /></div>
            <Button variant="outline" class="self-end" @click="filters = { search: '', period: 'all' }">Reset filter</Button>
        </div>
        </StickyFilter>
        <ScrollRegion label="Transaksi" :reset-key="rows.current_page + ':' + rows.per_page + ':' + (rows.data[0]?.ulid ?? '')" class="min-w-0">
<div class="space-y-3 lg:hidden">
            <article v-for="row in rows.data" :key="row.ulid" class="cursor-pointer space-y-2 rounded-md border p-3 hover:bg-muted/40 focus-within:bg-muted/40" @click="followRowDetail">
                <div class="flex flex-wrap justify-between gap-2"><strong class="break-words">{{ row.customer_snapshot.name }}</strong><span :class="['text-sm font-medium', badgeClass(row)]">{{ badgeText(row) }}</span></div>
                <p class="text-sm text-muted-foreground">{{ row.customer_snapshot.phone }}</p><p v-if="row.customer_snapshot.institution_name" class="text-xs text-muted-foreground">{{ row.customer_snapshot.institution_name }} {{ row.customer_snapshot.institution_group_name ?? '' }}</p><p v-if="row.picked_up_by_name && row.picked_up_by_name !== row.customer_snapshot.name" class="text-xs">Pengambil: {{ row.picked_up_by_name }}</p><p class="break-all text-xs text-muted-foreground">#{{ row.receipt_number }}</p><div class="mt-1 flex flex-wrap items-center gap-2"><PaymentStatusBadge :status="row.payment_status" /><span v-if="row.balance_due > 0" class="text-xs text-muted-foreground">Sisa {{ paymentRupiah(row.balance_due) }}</span></div>
                <div class="grid grid-cols-2 gap-2 rounded-lg bg-muted/40 p-3 text-sm"><div><p class="text-xs text-muted-foreground">Tanggal sewa</p><p>{{ formatRentalDate(row.pickup_date) }}</p></div><div><p class="text-xs text-muted-foreground">Batas kembali</p><p>{{ formatRentalDate(row.due_date) }}</p></div></div>
                <p v-if="row.pickup_pending" class="text-sm text-muted-foreground">Tanggal ambil belum tiba</p>
                <p class="text-sm font-medium">{{ row.units }} unit tercatat</p>
                <ScrollRegion data-row-no-navigation label="Barang pada transaksi" viewport-class="max-h-44"><ul class="space-y-1 text-sm"><li v-for="(item, i) in row.items" :key="i" class="break-words">{{ item.name }} × {{ item.quantity }}<span v-if="item.notes" class="block whitespace-pre-wrap text-xs text-muted-foreground">{{ item.notes }}</span></li></ul></ScrollRegion>
                <div class="flex justify-end"><Link data-row-detail :href="detailUrl(row)" preserve-state preserve-scroll :on-before="beforeDetail" class="inline-flex min-h-9 items-center gap-1 rounded-md px-2 text-sm font-medium text-primary hover:bg-accent" :aria-label="'Lihat transaksi ' + row.receipt_number">Lihat detail <ChevronRight class="size-4" /></Link></div>
            </article>
        </div>
        <div v-if="rows.data.length" class="hidden rounded-md border lg:block">
            <table class="w-full text-left text-sm"><thead class="bg-muted"><tr><th class="p-3">Pelanggan</th><th class="p-3">Barang</th><th class="p-3">Tanggal sewa</th><th class="p-3">Batas kembali</th><th class="p-3">Jatuh tempo</th><th class="w-12 p-3"><span class="sr-only">Buka transaksi</span></th></tr></thead>
                <tbody><tr v-for="row in rows.data" :key="row.ulid" class="cursor-pointer border-t align-top transition-colors hover:bg-muted/40 focus-within:bg-muted/40" @click="followRowDetail">
                    <td class="p-3"><strong>{{ row.customer_snapshot.name }}</strong><p class="text-xs text-muted-foreground">{{ row.customer_snapshot.phone }}</p><p v-if="row.customer_snapshot.institution_name" class="text-xs text-muted-foreground">{{ row.customer_snapshot.institution_name }} {{ row.customer_snapshot.institution_group_name ?? '' }}</p><p v-if="row.picked_up_by_name && row.picked_up_by_name !== row.customer_snapshot.name" class="text-xs">Pengambil: {{ row.picked_up_by_name }}</p><p class="break-all text-xs text-muted-foreground">#{{ row.receipt_number }}</p><div class="mt-1 flex flex-wrap items-center gap-2"><PaymentStatusBadge :status="row.payment_status" /><span v-if="row.balance_due > 0" class="text-xs text-muted-foreground">Sisa {{ paymentRupiah(row.balance_due) }}</span></div></td>
                    <td class="p-3"><p class="font-medium">{{ row.units }} unit</p><ScrollRegion data-row-no-navigation label="Barang pada transaksi" viewport-class="max-h-44"><ul><li v-for="(item, i) in row.items" :key="i" class="break-words">{{ item.name }} × {{ item.quantity }}<span v-if="item.notes" class="block whitespace-pre-wrap text-xs text-muted-foreground">{{ item.notes }}</span></li></ul></ScrollRegion></td>
                    <td class="p-3 whitespace-nowrap">{{ formatRentalDate(row.pickup_date) }}<p v-if="row.pickup_pending" class="text-xs text-muted-foreground">Ambil belum tiba</p></td><td class="p-3 whitespace-nowrap">{{ formatRentalDate(row.due_date) }}</td>
                    <td :class="['p-3 font-medium', badgeClass(row)]">{{ badgeText(row) }}</td>
                    <td class="p-3"><Link data-row-detail :href="detailUrl(row)" preserve-state preserve-scroll :on-before="beforeDetail" class="flex size-9 items-center justify-center rounded-md text-primary hover:bg-accent" :aria-label="'Lihat transaksi ' + row.receipt_number"><ChevronRight class="size-5" /></Link></td>
                </tr></tbody>
            </table>
        </div>
</ScrollRegion>
        <p v-if="!rows.data.length" class="rounded-md border p-6 text-center text-sm text-muted-foreground">Tidak ada transaksi aktif yang sesuai.</p>
        <PageControls :page="rows" label="transaksi" :disabled="filters.search.trim() !== props.filters.search || filters.period !== props.filters.period" />
        <RentalWorkspaceDialog v-if="selected_detail" :key="selected_detail.rental.ulid" :detail="selected_detail" :mode="detail_mode" @close="closeDetail" />
    </main>
</template>
