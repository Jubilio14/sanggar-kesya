<script setup lang="ts">
import StickyFilter from '@/components/shared/StickyFilter.vue';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import FilterSelect from '@/components/shared/FilterSelect.vue';
import PageControls from '@/components/shared/PageControls.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { ChevronRight, PackageCheck, Search, RotateCcw, Plus } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAutoFilter } from '@/composables/useAutoFilter';
import { create, index } from '@/routes/pos/rentals';
import { rupiah } from '@/lib/rentalPos';
import PaymentStatusBadge from '@/components/pos/PaymentStatusBadge.vue';
import RentalStatusBadge from '@/components/pos/RentalStatusBadge.vue';
import RentalWorkspaceDialog from '@/components/pos/RentalWorkspaceDialog.vue';
import { followRowDetail } from '@/lib/rowNavigation';
import { formatRentalDate, formatRentalDateTime, rentalDetailUrl, rentalListUrl, ADMIN_RENTALS_PATH, type RentalListProps, type RentalSummary } from '@/lib/rentalManagement';

const props = withDefaults(defineProps<RentalListProps & { workspace?: 'pos' | 'admin' }>(), { workspace: 'pos' });
const page = usePage();
const filters = ref({ ...props.filters });
const returns = computed(() => props.workspace !== 'admin' && props.filters.view === 'returns');
const stopPending = useAutoFilter(props.workspace === 'admin' ? ADMIN_RENTALS_PATH : index().url, filters);
const pendingFilter = computed(() => filters.value.search.trim() !== props.filters.search || filters.value.status !== props.filters.status);
function detailUrl(row: RentalSummary) { return rentalDetailUrl(page.url, row.ulid, returns.value ? 'return' : 'detail'); }
function beforeDetail() { if (pendingFilter.value) return false; stopPending(); return true; }
function closeDetail() { stopPending(); router.get(rentalListUrl(page.url), {}, { preserveState: true, preserveScroll: true, replace: true }); }
function resetFilter() { filters.value = { search: '', status: returns.value ? 'active' : '', view: props.filters.view }; }
function timing(row: RentalSummary) {
    if (row.status !== 'active') return null;
    if (row.pickup_date > props.as_of_date) return 'Belum diambil';
    if (row.due_date < props.as_of_date) return 'Terlambat';
    if (row.due_date === props.as_of_date) return 'Hari ini';
    return null;
}
</script>
<template>
    <Head :title="returns ? 'Pengembalian' : 'Riwayat Transaksi'" />
    <main :class="['min-w-0 space-y-4 @container', workspace === 'admin' ? 'p-4 sm:p-6' : 'mx-auto max-w-7xl']">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div><h1 class="text-2xl font-semibold tracking-tight">{{ returns ? 'Pengembalian' : 'Riwayat Transaksi' }}</h1><p class="mt-1 text-sm text-muted-foreground">{{ returns ? 'Pilih transaksi, periksa barang, dan selesaikan pengembalian.' : 'Cari dan lihat seluruh transaksi penyewaan.' }}</p></div>
            <Button as-child><Link :href="create()"><Plus class="size-4" /> Sewa baru</Link></Button>
        </header>
        <StickyFilter><div :class="['kesya-filter-bar grid items-end gap-3', returns ? 'sm:grid-cols-[minmax(0,1fr)_auto]' : 'sm:grid-cols-[minmax(0,1fr)_minmax(0,13rem)_auto]']">
            <div class="space-y-1.5"><Label for="search">Pencarian</Label><div class="relative"><Search class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" /><Input id="search" v-model="filters.search" class="pl-9" maxlength="100" placeholder="Nama, HP, instansi, no. nota…" /></div></div>
            <div v-if="!returns" class="space-y-1.5"><Label for="status">Status sewa</Label><FilterSelect id="status" v-model="filters.status" label="Status sewa" :options="[{ value: '', label: 'Semua status' }, { value: 'active', label: 'Aktif' }, { value: 'completed', label: 'Selesai' }, { value: 'cancelled', label: 'Dibatalkan' }]" /></div>
            <Button variant="outline" :disabled="!filters.search && filters.status === (returns ? 'active' : '')" @click="resetFilter"><RotateCcw class="size-4" /> Reset</Button>
        </div></StickyFilter>
        <section class="overflow-hidden rounded-xl border bg-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3"><h2 class="font-semibold">{{ rows.total }} {{ returns ? 'sewa aktif' : 'transaksi' }}</h2><span v-if="returns" class="text-xs text-muted-foreground">Klik transaksi untuk mengembalikan barang</span></div>
            <ScrollRegion v-if="rows.data.length" label="Transaksi" :reset-key="rows.current_page + ':' + rows.per_page + ':' + (rows.data[0]?.ulid ?? '')">
                <div class="divide-y @min-[60rem]:hidden">
                    <Link v-for="r in rows.data" :key="r.ulid" :href="detailUrl(r)" preserve-state preserve-scroll :on-before="beforeDetail" class="block space-y-3 p-4 hover:bg-muted/40">
                        <div class="flex items-start justify-between gap-2"><div class="min-w-0"><p class="text-xs text-muted-foreground">{{ r.receipt_number }}</p><p class="break-words font-semibold">{{ r.customer_snapshot.name }}</p><p class="text-xs text-muted-foreground">{{ r.customer_snapshot.phone }}</p><p v-if="r.customer_snapshot.institution_name" class="text-xs text-muted-foreground">{{ r.customer_snapshot.institution_name }} {{ r.customer_snapshot.institution_group_name ?? '' }}</p><p v-if="r.picked_up_by_name && r.picked_up_by_name !== r.customer_snapshot.name" class="text-xs">Pengambil: {{ r.picked_up_by_name }}</p></div><RentalStatusBadge :status="r.status" /></div>
                        <div class="grid grid-cols-2 gap-2 rounded-lg bg-muted/40 p-3 text-sm"><div><p class="text-xs text-muted-foreground">Tanggal sewa</p><p class="font-medium">{{ formatRentalDate(r.pickup_date) }}</p></div><div><p class="text-xs text-muted-foreground">Batas kembali</p><p class="font-medium">{{ formatRentalDate(r.due_date) }}</p><p v-if="timing(r)" :class="['text-xs', timing(r) === 'Terlambat' ? 'text-destructive' : 'text-muted-foreground']">{{ timing(r) }}</p></div></div>
                        <p v-if="r.returned_at" class="text-xs text-muted-foreground">Dikembalikan {{ formatRentalDateTime(r.returned_at) }}</p>
                        <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-semibold">{{ rupiah(r.total_amount) }}</p><div class="flex items-center gap-2"><PaymentStatusBadge v-if="r.status !== 'cancelled'" :status="r.payment_status" /><span v-if="r.status === 'active' && r.balance_due > 0" class="text-xs text-muted-foreground">Sisa {{ rupiah(r.balance_due) }}</span><ChevronRight class="size-4 text-primary" /></div></div>
                    </Link>
                </div>
                <table class="hidden w-full text-left text-sm @min-[60rem]:table">
                    <thead class="sticky top-0 z-10 bg-muted text-xs text-muted-foreground"><tr><th class="px-4 py-3">No. nota</th><th class="px-4 py-3">Pelanggan</th><th class="px-3 py-3">Tanggal sewa</th><th class="px-3 py-3">Batas kembali</th><th class="px-3 py-3 text-right">Total sewa</th><th class="px-3 py-3">Pembayaran</th><th class="px-3 py-3">Status sewa</th><th class="w-12 px-3 py-3"><span class="sr-only">Buka transaksi</span></th></tr></thead>
                    <tbody class="divide-y"><tr v-for="r in rows.data" :key="r.ulid" class="cursor-pointer transition-colors hover:bg-muted/40 focus-within:bg-muted/40" @click="followRowDetail">
                        <td class="px-4 py-4 font-medium whitespace-nowrap text-primary">{{ r.receipt_number }}</td><td class="px-4 py-4"><p class="break-words font-semibold">{{ r.customer_snapshot.name }}</p><p class="text-xs text-muted-foreground">{{ r.customer_snapshot.phone }}</p><p v-if="r.customer_snapshot.institution_name" class="text-xs text-muted-foreground">{{ r.customer_snapshot.institution_name }} {{ r.customer_snapshot.institution_group_name ?? '' }}</p><p v-if="r.picked_up_by_name && r.picked_up_by_name !== r.customer_snapshot.name" class="text-xs">Pengambil: {{ r.picked_up_by_name }}</p></td>
                        <td class="px-3 py-4 whitespace-nowrap">{{ formatRentalDate(r.pickup_date) }}</td><td class="px-3 py-4 whitespace-nowrap"><p class="font-medium">{{ formatRentalDate(r.due_date) }}</p><p v-if="timing(r)" :class="['text-xs', timing(r) === 'Terlambat' ? 'text-destructive' : 'text-muted-foreground']">{{ timing(r) }}</p></td>
                        <td class="px-3 py-4 text-right font-semibold whitespace-nowrap tabular-nums">{{ rupiah(r.total_amount) }}</td><td class="px-3 py-4"><template v-if="r.status !== 'cancelled'"><PaymentStatusBadge :status="r.payment_status" /><p v-if="r.balance_due > 0" class="mt-1 text-xs text-muted-foreground">Sisa {{ rupiah(r.balance_due) }}</p></template><span v-else class="text-muted-foreground">—</span></td>
                        <td class="px-3 py-4"><RentalStatusBadge :status="r.status" /><p v-if="r.returned_at" class="mt-1 text-xs text-muted-foreground">Kembali {{ formatRentalDateTime(r.returned_at) }}</p></td><td class="px-3 py-4"><Link data-row-detail :href="detailUrl(r)" preserve-state preserve-scroll :on-before="beforeDetail" class="flex size-9 items-center justify-center rounded-md text-primary hover:bg-accent" :aria-label="(returns ? 'Kembalikan barang ' : 'Lihat transaksi ') + r.receipt_number"><ChevronRight class="size-5" /></Link></td>
                    </tr></tbody>
                </table>
            </ScrollRegion>
            <div v-else class="flex flex-col items-center gap-2 p-10 text-center"><PackageCheck class="size-9 text-muted-foreground" /><p class="font-medium">{{ returns ? 'Tidak ada sewa aktif' : 'Tidak ada transaksi' }}</p><p class="text-sm text-muted-foreground">{{ filters.search ? 'Coba kata kunci lain.' : returns ? 'Transaksi yang perlu dikembalikan akan muncul di sini.' : 'Transaksi penyewaan akan muncul di sini.' }}</p></div>
            <div class="border-t px-3 py-2"><PageControls :page="rows" label="transaksi" :disabled="pendingFilter" compact /></div>
        </section>
        <RentalWorkspaceDialog v-if="selected_detail" :key="selected_detail.rental.ulid" :detail="selected_detail" :mode="detail_mode" @close="closeDetail" />
    </main>
</template>
