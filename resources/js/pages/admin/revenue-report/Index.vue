<script setup lang="ts">
import StickyFilter from '@/components/shared/StickyFilter.vue';
import FilterSelect from '@/components/shared/FilterSelect.vue';
import RevenueTrend from '@/components/revenue/RevenueTrend.vue';
import RevenueMethods from '@/components/revenue/RevenueMethods.vue';
import RevenuePayments from '@/components/revenue/RevenuePayments.vue';
import { Head, router } from '@inertiajs/vue3';
import { ArrowDownLeft, ArrowUpRight, CalendarDays, Download, ReceiptText, RefreshCw, RotateCcw } from '@lucide/vue';
import { computed, onScopeDispose, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import { dashboard } from '@/routes/admin';
import { index } from '@/routes/admin/revenue-report';
import { rupiah } from '@/lib/rentalPos';
import type { Pagination } from '@/lib/rentalManagement';
import { formatReportRange, reportDateError, reportPresets, type RevenueFilters, type RevenueSummary, type RevenueBreakdown, type RevenueDay, type RevenueMovement } from '@/lib/revenuePresentation';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Laporan Pendapatan', href: index() }] } });
type Method = { ulid: string; name: string; is_active: boolean };
const props = defineProps<{ filters: RevenueFilters; defaults: RevenueFilters; summary: RevenueSummary; methods: Method[]; breakdown: RevenueBreakdown[]; daily: RevenueDay[]; rows: Pagination<RevenueMovement>; export_url: string; errors?: Record<string, string> }>();
const draft = ref({ ...props.filters });
const busy = ref(false);
const dateError = computed(() => reportDateError(draft.value.from, draft.value.to));
const dirty = computed(() => Object.keys(props.filters).some(k => draft.value[k as keyof RevenueFilters] !== props.filters[k as keyof RevenueFilters]));
const pending = computed(() => dirty.value || busy.value);
const presets = computed(() => reportPresets(props.defaults));
const methodOptions = computed(() => [
    { value: 'all', label: 'Semua metode' },
    ...props.methods.map(m => ({ value: m.ulid, label: m.name + (m.is_active ? '' : ' (nonaktif)') })),
    { value: 'unknown', label: 'Metode tidak tercatat' },
]);
const appliedMethod = computed(() => methodOptions.value.find(option => option.value === props.filters.method)?.label ?? 'Metode tidak tercatat');
const appliedKey = computed(() => JSON.stringify(props.filters));
const isDefault = computed(() => Object.keys(props.defaults).every(k => draft.value[k as keyof RevenueFilters] === props.defaults[k as keyof RevenueFilters]));
const serverError = computed(() => props.errors?.from || props.errors?.to || props.errors?.method || '');

let timer: ReturnType<typeof setTimeout> | undefined;
let cancel: (() => void) | undefined;
let revision = 0;
function stop() { revision++; clearTimeout(timer); const previous = cancel; cancel = undefined; previous?.(); busy.value = false; }
function refresh() {
    stop();
    if (dateError.value) return;
    const current = revision;
    busy.value = true;
    router.get(index().url, { ...draft.value, per_page: props.rows.per_page }, { preserveState: true, preserveScroll: true, replace: true,
        onCancelToken: token => { if (revision !== current) token.cancel(); else cancel = () => token.cancel(); },
        onFinish: () => { if (revision === current) { busy.value = false; cancel = undefined; } },
    });
}
watch(draft, () => { stop(); if (!dateError.value && dirty.value) timer = setTimeout(refresh, 300); }, { deep: true });
onScopeDispose(stop);

function choosePeriod(period: { from: string; to: string }) {
    draft.value = { ...draft.value, from: period.from, to: period.to };
}
function resetFilters() { draft.value = { ...props.defaults }; }
function chooseMethod(method: string) {
    draft.value.method = props.filters.method === method ? 'all' : method;
}
</script>

<template>
    <Head title="Laporan Pendapatan" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6 @container">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Laporan Pendapatan</h1>
                <p class="mt-1 text-sm text-muted-foreground">Pantau penerimaan kas berdasarkan tanggal pembayaran (WIB).</p>
            </div>
            <Button v-if="!pending && !dateError && !serverError" as-child><a :href="export_url"><Download class="size-4" aria-hidden="true" /> Unduh CSV</a></Button>
            <Button v-else disabled><Download class="size-4" aria-hidden="true" /> Unduh CSV</Button>
        </header>
        <StickyFilter label="Filter laporan">
        <section aria-label="Filter laporan" class="space-y-3 rounded-xl border bg-card p-3.5 sm:p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Pilihan periode">
                    <Button v-for="period in presets" :key="period.label" type="button" size="sm" variant="ghost"
                        :class="draft.from === period.from && draft.to === period.to ? 'bg-accent text-accent-foreground hover:bg-accent' : 'text-muted-foreground'"
                        :aria-pressed="draft.from === period.from && draft.to === period.to" @click="choosePeriod(period)">{{ period.label }}</Button>
                </div>
                <div class="flex items-center gap-1.5">
                    <Button type="button" variant="ghost" size="sm" :disabled="isDefault" @click="resetFilters"><RotateCcw class="size-4" aria-hidden="true" /> Reset</Button>
                    <Button type="button" variant="outline" size="sm" :disabled="busy || !!dateError" @click="refresh"><RefreshCw :class="busy ? 'animate-spin' : ''" class="size-4" aria-hidden="true" /> {{ busy ? 'Memuat…' : 'Muat ulang' }}</Button>
                </div>
            </div>
            <div class="grid min-w-0 gap-3 @min-[36rem]:grid-cols-2 @min-[50rem]:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.3fr)]">
                <div class="min-w-0 space-y-1.5">
                    <Label for="report-from" required>Dari tanggal</Label>
                    <Input id="report-from" v-model="draft.from" type="date" required />
                    <InputError :message="errors?.from" />
                </div>
                <div class="min-w-0 space-y-1.5">
                    <Label for="report-to" required>Sampai tanggal</Label>
                    <Input id="report-to" v-model="draft.to" type="date" required />
                    <InputError :message="errors?.to || dateError" />
                </div>
                <div class="min-w-0 space-y-1.5 @min-[36rem]:col-span-2 @min-[50rem]:col-span-1">
                    <Label for="report-method">Metode pembayaran</Label>
                    <FilterSelect id="report-method" v-model="draft.method" label="Metode pembayaran" :options="methodOptions" />
                    <InputError :message="errors?.method" />
                </div>
            </div>
            <p v-if="pending" role="status" class="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground">{{ dateError || serverError || (busy ? 'Memuat laporan baru…' : 'Menyiapkan filter…') }} Hasil di bawah masih mengikuti periode terakhir yang berhasil dimuat.</p>
        </section>
        </StickyFilter>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2 text-sm font-medium">
                <CalendarDays class="size-4 shrink-0 text-primary" aria-hidden="true" />
                <span>{{ formatReportRange(filters.from, filters.to) }}</span>
            </div>
            <span v-if="filters.method !== 'all'" class="text-sm text-muted-foreground [overflow-wrap:anywhere]">{{ appliedMethod }}</span>
        </div>

        <section aria-label="Ringkasan pendapatan" class="grid min-w-0 gap-3 @min-[57rem]:grid-cols-[minmax(0,1fr)_minmax(0,1.95fr)]">
            <div class="flex min-w-0 flex-col justify-between gap-4 rounded-xl bg-primary p-5 text-primary-foreground sm:p-6">
                <div>
                    <h2 class="text-sm font-medium text-primary-foreground/85">{{ summary.refunded > 0 ? 'Penerimaan bersih' : 'Total pendapatan' }}</h2>
                    <p class="mt-2 text-3xl font-semibold leading-tight tracking-tight tabular-nums [overflow-wrap:anywhere] sm:text-4xl">{{ rupiah(summary.net) }}</p>
                </div>
                <p class="text-xs leading-relaxed text-primary-foreground/85">{{ summary.refunded > 0 ? 'Uang masuk setelah refund. Bukan laba bersih usaha.' : 'Total pembayaran yang diterima pada periode ini.' }}</p>
            </div>
            <div class="min-w-0 overflow-hidden rounded-xl border bg-card">
                <dl class="grid" :class="summary.refunded > 0 ? 'grid-cols-2 @min-[34rem]:grid-cols-3' : 'grid-cols-1'">
                    <div v-if="summary.refunded > 0" class="min-w-0 border-r p-4 sm:p-5">
                        <dt class="flex min-h-10 items-start gap-1.5 text-sm text-muted-foreground"><ArrowDownLeft class="mt-0.5 size-4 shrink-0 text-green-700 dark:text-green-400" aria-hidden="true" /> Uang masuk</dt>
                        <dd class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere] sm:text-2xl">{{ rupiah(summary.received) }}</dd>
                    </div>
                    <div v-if="summary.refunded > 0" class="min-w-0 p-4 @min-[34rem]:border-r sm:p-5">
                        <dt class="flex min-h-10 items-start gap-1.5 text-sm text-muted-foreground"><ArrowUpRight class="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" /> Refund</dt>
                        <dd class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere] sm:text-2xl">{{ rupiah(summary.refunded) }}</dd>
                    </div>
                    <div class="min-w-0 p-4 sm:p-5" :class="summary.refunded > 0 ? 'col-span-2 border-t @min-[34rem]:col-span-1 @min-[34rem]:border-t-0' : ''">
                        <dt class="flex min-h-10 items-start gap-1.5 text-sm text-muted-foreground"><ReceiptText class="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" /> Transaksi tercatat</dt>
                        <dd class="mt-2 text-xl font-semibold tabular-nums sm:text-2xl">{{ summary.rentals.toLocaleString('id-ID') }}</dd>
                        <p class="mt-1 text-xs text-muted-foreground">{{ summary.movements.toLocaleString('id-ID') }} catatan pembayaran{{ summary.refunded > 0 ? '/refund' : '' }}</p>
                    </div>
                </dl>
                <div class="border-t bg-muted/35 px-4 py-3 sm:px-5">
                    <h3 class="mb-2 text-xs font-medium text-muted-foreground">Rincian uang masuk</h3>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 @min-[34rem]:grid-cols-3">
                        <div class="min-w-0"><dt class="text-xs text-muted-foreground">Lunas langsung</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums [overflow-wrap:anywhere]">{{ rupiah(summary.initial) }}</dd></div>
                        <div class="min-w-0"><dt class="text-xs text-muted-foreground">DP</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums">{{ rupiah(summary.deposit) }}</dd></div>
                        <div class="min-w-0"><dt class="text-xs text-muted-foreground">Pelunasan</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums">{{ rupiah(summary.settlement) }}</dd></div>
                        <div class="min-w-0"><dt class="text-xs text-muted-foreground">Pembayaran tambahan</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums [overflow-wrap:anywhere]">{{ rupiah(summary.additional) }}</dd></div>
                        <div v-if="summary.late_fee !== 0" class="min-w-0"><dt class="text-xs text-muted-foreground">Denda diterima</dt><dd class="mt-0.5 text-sm font-semibold tabular-nums [overflow-wrap:anywhere]">{{ rupiah(summary.late_fee) }}</dd></div>
                    </dl>
                </div>
            </div>
        </section>

        <div class="grid min-w-0 gap-4 @min-[58rem]:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <RevenueTrend :from="filters.from" :to="filters.to" :daily="daily" />
            <RevenueMethods :methods="breakdown" :received="summary.received" :selected="filters.method" :disabled="pending" :reset-key="appliedKey" @select="chooseMethod" />
        </div>

        <RevenuePayments :rows="rows" :imported="summary.imported" :disabled="pending" :reset-key="appliedKey" />
    </main>
</template>
