<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAutoFilter } from '@/composables/useAutoFilter';
import { index } from '@/routes/pos/monitoring';
import { show } from '@/routes/pos/rentals';
import { monitoringLabels, type MonitoringPeriod, type MonitoringRow, type MonitoringStats } from '@/lib/rentalMonitoring';
import type { Pagination } from '@/lib/rentalManagement';

const props = defineProps<{ rows: Pagination<MonitoringRow>; stats: MonitoringStats; filters: { search: string; period: MonitoringPeriod }; as_of_date: string }>();
const filters = ref({ ...props.filters });
const stopPending = useAutoFilter(index().url, filters);
const periods: MonitoringPeriod[] = ['all', 'overdue', 'today', 'tomorrow', 'upcoming'];
const refreshing = ref(false);
function refresh() {
    stopPending();
    router.get(index().url, { ...filters.value }, { preserveState: true, preserveScroll: true, replace: true, onStart: () => refreshing.value = true, onFinish: () => refreshing.value = false });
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
            <div><h1 class="text-xl font-semibold">Monitoring Penyewaan</h1><p class="text-sm text-muted-foreground">Pantau transaksi aktif dan barang yang masih dialokasikan. Per {{ as_of_date }} (WIB).</p></div>
            <Button variant="outline" :disabled="refreshing" @click="refresh">{{ refreshing ? 'Memuat…' : 'Muat ulang' }}</Button>
        </header>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
            <button v-for="period in periods" :key="period" type="button" :aria-pressed="filters.period === period" :class="['cursor-pointer rounded-md border p-3 text-left hover:bg-muted/50', filters.period === period ? 'ring-2 ring-primary' : '']" @click="filters.period = period">
                <p class="text-sm text-muted-foreground">{{ monitoringLabels[period] }}</p>
                <p :class="['mt-1 text-2xl font-semibold', period === 'overdue' ? 'text-red-700 dark:text-red-400' : '']">{{ count(period) }}</p>
            </button>
        </div>
        <div class="grid grid-cols-2 gap-3"><div class="rounded-md border p-3"><p class="text-sm text-muted-foreground">Customer dengan transaksi aktif</p><p class="text-xl font-semibold">{{ stats.customers }}</p></div><div class="rounded-md border p-3"><p class="text-sm text-muted-foreground">Unit barang dialokasikan</p><p class="text-xl font-semibold">{{ stats.units }}</p></div></div>
        <p class="text-xs text-muted-foreground">Ringkasan seluruh transaksi aktif, tidak mengikuti pencarian. Transaksi dengan tanggal ambil mendatang tetap mengalokasikan stok.</p>
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="space-y-2"><Label for="monitor-search">Pencarian</Label><Input id="monitor-search" v-model="filters.search" maxlength="100" placeholder="Nama, HP, barang, referensi…" /></div>
            <div class="space-y-2"><Label for="monitor-period">Jatuh tempo</Label><select id="monitor-period" v-model="filters.period" class="h-10 w-full cursor-pointer rounded-md border bg-background px-2 text-sm"><option v-for="p in periods" :key="p" :value="p">{{ monitoringLabels[p] }}</option></select></div>
            <Button variant="ghost" class="self-end" @click="filters = { search: '', period: 'all' }">Reset filter</Button>
        </div>
        <div class="space-y-3 md:hidden">
            <article v-for="row in rows.data" :key="row.ulid" class="space-y-2 rounded-md border p-3">
                <div class="flex flex-wrap justify-between gap-2"><strong class="break-words">{{ row.customer_snapshot.name }}</strong><span :class="['text-sm font-medium', badgeClass(row)]">{{ badgeText(row) }}</span></div>
                <p class="text-sm text-muted-foreground">{{ row.customer_snapshot.phone }}</p><p class="break-all text-xs text-muted-foreground">#{{ row.ulid }}</p>
                <p class="text-sm">Ambil {{ row.pickup_date }} · Kembali {{ row.due_date }}</p>
                <p v-if="row.pickup_pending" class="text-sm text-muted-foreground">Tanggal ambil belum tiba</p>
                <p class="text-sm font-medium">{{ row.units }} unit dialokasikan</p>
                <ul class="space-y-1 text-sm"><li v-for="(item, i) in row.items" :key="i" class="break-words">{{ item.name }} × {{ item.quantity }}</li></ul>
                <Button as-child variant="outline" class="w-full"><Link :href="show({ rental: row.ulid })">{{ row.pickup_pending ? 'Lihat detail' : 'Detail / Pengembalian' }}</Link></Button>
            </article>
        </div>
        <div v-if="rows.data.length" class="hidden overflow-x-auto rounded-md border md:block">
            <table class="w-full text-left text-sm"><thead class="bg-muted"><tr><th class="p-3">Customer</th><th class="p-3">Barang</th><th class="p-3">Tanggal sewa</th><th class="p-3">Jatuh tempo</th><th class="p-3">Aksi</th></tr></thead>
                <tbody><tr v-for="row in rows.data" :key="row.ulid" class="border-t align-top">
                    <td class="p-3"><strong>{{ row.customer_snapshot.name }}</strong><p class="text-xs text-muted-foreground">{{ row.customer_snapshot.phone }}</p><p class="break-all text-xs text-muted-foreground">#{{ row.ulid }}</p></td>
                    <td class="p-3"><p class="font-medium">{{ row.units }} unit</p><ul><li v-for="(item, i) in row.items" :key="i" class="break-words">{{ item.name }} × {{ item.quantity }}</li></ul></td>
                    <td class="p-3 whitespace-nowrap">{{ row.pickup_date }}<br />{{ row.due_date }}<p v-if="row.pickup_pending" class="text-xs text-muted-foreground">Ambil belum tiba</p></td>
                    <td :class="['p-3 font-medium', badgeClass(row)]">{{ badgeText(row) }}</td>
                    <td class="p-3"><Button as-child variant="outline" size="sm"><Link :href="show({ rental: row.ulid })">{{ row.pickup_pending ? 'Detail' : 'Detail / Kembali' }}</Link></Button></td>
                </tr></tbody>
            </table>
        </div>
        <p v-if="!rows.data.length" class="rounded-md border p-6 text-center text-sm text-muted-foreground">Tidak ada transaksi aktif yang sesuai.</p>
        <footer class="flex flex-wrap items-center justify-between gap-2 text-sm"><span>{{ rows.total }} transaksi · Halaman {{ rows.current_page }}/{{ rows.last_page }}</span><div class="flex gap-2"><Button v-if="rows.prev_page_url" as-child variant="outline" size="sm"><Link :href="rows.prev_page_url">Sebelumnya</Link></Button><Button v-if="rows.next_page_url" as-child variant="outline" size="sm"><Link :href="rows.next_page_url">Berikutnya</Link></Button></div></footer>
    </main>
</template>
