<script setup lang="ts">
import { followRowDetail } from '@/lib/rowNavigation';
import { Link } from '@inertiajs/vue3';
import { ChevronRight, ReceiptText } from '@lucide/vue';
import PageControls from '@/components/shared/PageControls.vue';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import { ADMIN_RENTALS_PATH, rentalDetailUrl } from '@/lib/rentalManagement';
import { rupiah } from '@/lib/rentalPos';
import { formatReportDate, paymentKind, type RevenueMovement } from '@/lib/revenuePresentation';
import type { Pagination } from '@/lib/rentalManagement';

defineProps<{ rows: Pagination<RevenueMovement>; imported: number; disabled: boolean; resetKey: string }>();
const signedAmount = (amount: number) => (amount < 0 ? '−' : '+') + rupiah(Math.abs(amount));
</script>

<template>
    <section aria-labelledby="revenue-payments-title" class="min-w-0 overflow-hidden rounded-xl border bg-card @container">
        <header class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-4 sm:px-5">
            <div>
                <h2 id="revenue-payments-title" class="font-semibold">Rincian pembayaran</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">Pembayaran yang tercatat (WIB).</p>
            </div>
            <span v-if="imported" class="text-xs text-muted-foreground">{{ imported }} catatan historis</span>
        </header>
        <ScrollRegion label="Rincian pembayaran" :reset-key="resetKey + ':' + rows.current_page + ':' + rows.per_page + ':' + (rows.data[0]?.ulid ?? '')"
            viewport-class="max-h-[min(55dvh,34rem)]">
            <template v-if="rows.data.length">
                <div class="divide-y @min-[49rem]:hidden">
                    <article v-for="row in rows.data" :key="row.ulid" class="grid min-w-0 cursor-pointer grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-2 px-4 py-3 hover:bg-muted/40 focus-within:bg-muted/40" @click="followRowDetail">
                        <div class="min-w-0 space-y-1">
                            <p class="font-semibold [overflow-wrap:anywhere]">{{ row.customer }}</p>
                            <p class="text-xs text-muted-foreground [overflow-wrap:anywhere]">{{ paymentKind(row.kind, row.kind_label) }} · {{ row.method_name }}</p>
                            <p class="text-xs text-muted-foreground">{{ formatReportDate(row.occurred_at.slice(0, 10)) }} · {{ row.occurred_at.slice(11) }} WIB{{ row.imported ? ' · Data lama' : '' }}</p>
                        </div>
                        <div class="min-w-0 space-y-1.5 text-right">
                            <p class="max-w-[9rem] text-sm font-semibold tabular-nums [overflow-wrap:anywhere]" :class="row.amount < 0 ? 'text-destructive' : 'text-green-700 dark:text-green-400'">{{ signedAmount(row.amount) }}</p>
                            <Link data-row-detail :href="rentalDetailUrl(ADMIN_RENTALS_PATH, row.rental_ulid, 'detail')" :aria-label="'Lihat transaksi ' + row.receipt_number" :title="'#' + row.rental_ulid" class="inline-flex min-h-9 items-center gap-1 rounded-sm text-xs font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring">
                                {{ row.receipt_number }} <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
                            </Link>
                        </div>
                    </article>
                </div>
                <table class="hidden w-full table-fixed border-separate border-spacing-0 text-left text-sm @min-[49rem]:table">
                    <caption class="sr-only">Rincian pembayaran dan refund</caption>
                    <colgroup><col class="w-[19%]" /><col class="w-[26%]" /><col class="w-[20%]" /><col /><col class="w-[10rem]" /></colgroup>
                    <thead class="sticky top-0 z-[2] bg-muted">
                        <tr class="text-xs text-muted-foreground">
                            <th scope="col" class="border-b px-4 py-3 font-medium">Tanggal</th>
                            <th scope="col" class="border-b px-4 py-3 font-medium">Pelanggan / transaksi</th>
                            <th scope="col" class="border-b px-4 py-3 font-medium">Jenis pembayaran</th>
                            <th scope="col" class="border-b px-4 py-3 font-medium">Metode</th>
                            <th scope="col" class="border-b px-4 py-3 text-right font-medium">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows.data" :key="row.ulid" class="cursor-pointer transition-colors hover:bg-muted/40 focus-within:bg-muted/40 [&:not(:last-child)>*]:border-b" @click="followRowDetail">
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ formatReportDate(row.occurred_at.slice(0, 10)) }}</p>
                                <p class="mt-0.5 text-xs tabular-nums text-muted-foreground">{{ row.occurred_at.slice(11) }} WIB</p>
                                <p v-if="row.imported" class="mt-0.5 text-xs text-muted-foreground" title="Diimpor dari riwayat transaksi sebelumnya">Data lama</p>
                            </td>
                            <th scope="row" class="bg-transparent! px-4 py-3 text-left font-medium text-foreground!">
                                <p class="font-semibold [overflow-wrap:anywhere]">{{ row.customer }}</p>
                                <Link data-row-detail :href="rentalDetailUrl(ADMIN_RENTALS_PATH, row.rental_ulid, 'detail')" :aria-label="'Lihat transaksi ' + row.receipt_number" :title="'#' + row.rental_ulid" class="mt-0.5 inline-flex min-h-7 items-center gap-1 rounded-sm text-xs font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring">
                                    {{ row.receipt_number }} <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
                                </Link>
                            </th>
                            <td class="px-4 py-3 [overflow-wrap:anywhere]">{{ paymentKind(row.kind, row.kind_label) }}</td>
                            <td class="px-4 py-3 [overflow-wrap:anywhere]">{{ row.method_name }}</td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums [overflow-wrap:anywhere]" :class="row.amount < 0 ? 'text-destructive' : 'text-green-700 dark:text-green-400'">{{ signedAmount(row.amount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </template>
            <div v-else class="flex flex-col items-center gap-2 px-4 py-9 text-center text-sm text-muted-foreground">
                <ReceiptText class="size-6 text-primary/70" aria-hidden="true" />
                <p>{{ rows.total ? 'Tidak ada pembayaran pada halaman ini.' : 'Tidak ada pembayaran pada periode dan metode ini.' }}</p>
            </div>
        </ScrollRegion>
        <div class="border-t px-1">
            <PageControls :page="rows" label="pembayaran" :disabled="disabled" class="rounded-none! border-0! bg-transparent!" />
        </div>
    </section>
</template>
