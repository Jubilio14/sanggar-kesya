<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onScopeDispose, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import { dashboard } from '@/routes/admin';
import { index } from '@/routes/admin/revenue-report';
import { show } from '@/routes/pos/rentals';
import { rupiah } from '@/lib/rentalPos';
import type { Pagination } from '@/lib/rentalManagement';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Laporan Pendapatan', href: index() }] } });
type Filters = { from: string; to: string; method: string };
type Totals = { received: number; refunded: number; net: number; movements: number };
type Summary = Totals & { initial: number; additional: number; late_fee: number; rentals: number; imported: number };
type Method = { ulid: string; name: string; is_active: boolean };
type Breakdown = Totals & { method: string; name: string; is_active: boolean | null };
type Movement = { ulid: string; rental_ulid: string; customer: string; kind: string; kind_label: string; method_name: string; amount: number; imported: boolean; occurred_at: string };
const props = defineProps<{ filters: Filters; defaults: Filters; summary: Summary; methods: Method[]; breakdown: Breakdown[]; rows: Pagination<Movement>; export_url: string; errors?: Record<string, string> }>();
const draft = ref({ ...props.filters });
const busy = ref(false);
const dateError = computed(() => {
    const { from, to } = draft.value;
    if (!from || !to) return 'Isi kedua tanggal.';
    if (from > to) return 'Tanggal akhir tidak boleh sebelum tanggal awal.';
    if ((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86400000 > 365) return 'Periode maksimal 366 hari kalender.';
    return '';
});
const dirty = computed(() => Object.keys(props.filters).some(k => draft.value[k as keyof Filters] !== props.filters[k as keyof Filters]));
let timer: ReturnType<typeof setTimeout> | undefined;
let cancel: (() => void) | undefined;
let revision = 0;
function stop() { revision++; clearTimeout(timer); const previous = cancel; cancel = undefined; previous?.(); busy.value = false; }
function refresh() {
    stop();
    if (dateError.value) return;
    const current = revision;
    busy.value = true;
    router.get(index().url, { ...draft.value }, { preserveState: true, preserveScroll: true, replace: true,
        onCancelToken: token => { if (revision !== current) token.cancel(); else cancel = () => token.cancel(); },
        onFinish: () => { if (revision === current) { busy.value = false; cancel = undefined; } },
    });
}
watch(draft, () => { stop(); if (!dateError.value && dirty.value) timer = setTimeout(refresh, 300); }, { deep: true });
onScopeDispose(stop);
const cards = computed(() => [
    { label: 'Penerimaan bersih', value: props.summary.net }, { label: 'Uang masuk', value: props.summary.received },
    { label: 'Refund', value: props.summary.refunded }, { label: 'Pelunasan awal', value: props.summary.initial },
    { label: 'Pembayaran tambahan', value: props.summary.additional }, { label: 'Denda dibayar', value: props.summary.late_fee },
]);
</script>

<template>
    <Head title="Laporan Pendapatan" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div><h1 class="text-xl font-semibold">Laporan Pendapatan</h1><p class="text-sm text-muted-foreground">Berdasarkan tanggal pencatatan pembayaran dan refund (WIB), bukan tanggal sewa.</p></div>
            <Button v-if="!dirty && !busy && !dateError" as-child variant="outline"><a :href="export_url">Export CSV</a></Button>
            <Button v-else disabled variant="outline">Export CSV</Button>
        </header>
        <section class="space-y-3 rounded-md border p-3">
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="space-y-2"><Label for="report-from" required>Dari tanggal</Label><Input id="report-from" v-model="draft.from" type="date" required /><InputError :message="errors?.from" /></div>
                <div class="space-y-2"><Label for="report-to" required>Sampai tanggal</Label><Input id="report-to" v-model="draft.to" type="date" required /><InputError :message="errors?.to || dateError" /></div>
                <div class="space-y-2"><Label for="report-method">Metode pembayaran</Label><select id="report-method" v-model="draft.method" class="h-10 w-full cursor-pointer rounded-md border bg-background px-2 text-sm"><option value="all">Semua metode</option><option v-for="method in methods" :key="method.ulid" :value="method.ulid">{{ method.name }}{{ method.is_active ? '' : ' (nonaktif)' }}</option><option value="unknown">Metode tidak tercatat</option></select><InputError :message="errors?.method" /></div>
            </div>
            <div class="flex flex-wrap items-center gap-2"><Button variant="outline" :disabled="busy || !!dateError" @click="refresh">{{ busy ? 'Memuat…' : 'Muat ulang' }}</Button><Button variant="ghost" @click="draft = { ...defaults }">Reset filter</Button><p v-if="dirty" class="text-xs text-muted-foreground">Hasil di bawah masih mengikuti filter terakhir yang berhasil dimuat.</p></div>
        </section>
        <p class="text-sm text-muted-foreground">Periode laporan: {{ filters.from }} — {{ filters.to }} · {{ summary.movements }} pergerakan · {{ summary.rentals }} transaksi dengan pergerakan uang.</p>
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-3"><div v-for="card in cards" :key="card.label" class="min-w-0 rounded-md border p-3"><p class="text-sm text-muted-foreground">{{ card.label }}</p><p class="mt-1 break-words text-lg font-semibold tabular-nums sm:text-xl">{{ rupiah(card.value) }}</p></div></div>
        <p class="text-xs text-muted-foreground">Penerimaan bersih = uang masuk dikurangi refund. Transaksi gratis dan denda dibebaskan tidak menambah penerimaan. Laporan ini bukan laporan laba rugi.</p>
        <section class="space-y-2"><h2 class="font-semibold">Ringkasan per metode pembayaran</h2><p class="text-xs text-muted-foreground">Dikelompokkan menurut identitas metode, dengan nama master terbaru. Nama historis tetap tampil pada rincian.</p>
            <div class="overflow-x-auto rounded-md border"><table class="w-full text-left text-sm"><thead class="bg-muted"><tr><th class="p-3">Metode</th><th class="p-3 text-right">Uang masuk</th><th class="p-3 text-right">Refund</th><th class="p-3 text-right">Bersih</th></tr></thead><tbody><tr v-for="item in breakdown" :key="item.method" class="border-t"><td class="p-3"><button type="button" class="cursor-pointer text-left underline" @click="draft.method = item.method">{{ item.name }}</button><p class="text-xs text-muted-foreground">{{ item.movements }} pergerakan{{ item.is_active === false ? ' · Nonaktif' : '' }}</p></td><td class="p-3 text-right whitespace-nowrap">{{ rupiah(item.received) }}</td><td class="p-3 text-right whitespace-nowrap">{{ rupiah(item.refunded) }}</td><td class="p-3 text-right whitespace-nowrap font-medium">{{ rupiah(item.net) }}</td></tr><tr v-if="!breakdown.length"><td colspan="4" class="p-4 text-center text-muted-foreground">Tidak ada pergerakan pembayaran.</td></tr></tbody></table></div>
        </section>
        <section class="space-y-2"><h2 class="font-semibold">Rincian pergerakan pembayaran</h2><p v-if="summary.imported" class="text-xs text-muted-foreground">{{ summary.imported }} record hasil impor historis berdasarkan audit lama.</p>
            <div class="space-y-2 md:hidden"><article v-for="row in rows.data" :key="row.ulid" class="space-y-1 rounded-md border p-3"><div class="flex flex-wrap justify-between gap-2"><strong>{{ row.kind_label }}</strong><strong :class="row.amount < 0 ? 'text-red-700 dark:text-red-400' : ''">{{ rupiah(row.amount) }}</strong></div><p class="text-sm">{{ row.customer }} · {{ row.method_name }}</p><p class="text-xs text-muted-foreground">{{ row.occurred_at }} WIB{{ row.imported ? ' · Impor historis' : '' }}</p><Link :href="show({ rental: row.rental_ulid })" class="break-all text-xs underline">#{{ row.rental_ulid }}</Link></article></div>
            <div v-if="rows.data.length" class="hidden overflow-x-auto rounded-md border md:block"><table class="w-full text-left text-sm"><thead class="bg-muted"><tr><th class="p-3">Waktu (WIB)</th><th class="p-3">Transaksi</th><th class="p-3">Jenis</th><th class="p-3">Metode (snapshot)</th><th class="p-3 text-right">Jumlah</th></tr></thead><tbody><tr v-for="row in rows.data" :key="row.ulid" class="border-t align-top"><td class="p-3 whitespace-nowrap">{{ row.occurred_at }}<p v-if="row.imported" class="text-xs text-muted-foreground">Impor historis</p></td><td class="p-3"><p>{{ row.customer }}</p><Link :href="show({ rental: row.rental_ulid })" class="break-all text-xs underline">#{{ row.rental_ulid }}</Link></td><td class="p-3">{{ row.kind_label }}</td><td class="p-3">{{ row.method_name }}</td><td :class="['p-3 text-right whitespace-nowrap font-medium', row.amount < 0 ? 'text-red-700 dark:text-red-400' : '']">{{ rupiah(row.amount) }}</td></tr></tbody></table></div>
            <p v-if="!rows.data.length" class="rounded-md border p-4 text-center text-sm text-muted-foreground">Tidak ada pembayaran untuk filter ini.</p>
            <footer class="flex flex-wrap items-center justify-between gap-2 text-sm"><span>{{ rows.total }} record · Halaman {{ rows.current_page }}/{{ rows.last_page }}</span><div class="flex gap-2"><Button v-if="rows.prev_page_url && !dirty && !busy" as-child variant="outline" size="sm"><Link :href="rows.prev_page_url">Sebelumnya</Link></Button><Button v-if="rows.next_page_url && !dirty && !busy" as-child variant="outline" size="sm"><Link :href="rows.next_page_url">Berikutnya</Link></Button></div></footer>
        </section>
    </main>
</template>
