<script setup lang="ts">
import PaymentStatusBadge from "@/components/pos/PaymentStatusBadge.vue";
import { followRowDetail } from '@/lib/rowNavigation';
import PageControls from '@/components/shared/PageControls.vue';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight, ReceiptText } from '@lucide/vue';
import { ADMIN_RENTALS_PATH, rentalDetailUrl } from '@/lib/rentalManagement';
import { rupiah } from '@/lib/rentalPos';
import { statusLabel, type Pagination, type RentalSummary } from '@/lib/rentalManagement';
import { formatCustomerRentalDate } from '@/lib/customerPresentation';

defineProps<{ rentals: Pagination<RentalSummary> }>();

function statusTone(status: string) {
    if (status === 'active') return 'text-primary';
    if (status === 'completed') return 'text-green-700 dark:text-green-400';
    if (status === 'cancelled') return 'text-destructive';
    return 'text-muted-foreground';
}
</script>

<template>
    <section aria-labelledby="customer-rentals-title" class="min-w-0 overflow-hidden rounded-xl border bg-card @container">
        <header class="border-b px-4 py-4 sm:px-5">
            <div class="flex flex-wrap items-center gap-2">
                <h2 id="customer-rentals-title" class="font-semibold">Riwayat penyewaan</h2>
                <span class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium tabular-nums text-muted-foreground">{{ rentals.total }}</span>
            </div>
            <p class="mt-1 text-xs text-muted-foreground">Total transaksi, termasuk yang dibatalkan; bukan penerimaan bersih.</p>
        </header>
        <ScrollRegion label="Transaksi pelanggan" :reset-key="rentals.current_page + ':' + rentals.per_page + ':' + (rentals.data[0]?.ulid ?? '')"
            viewport-class="max-h-[min(50dvh,27rem)]">
            <template v-if="rentals.data.length">
                <div class="divide-y @min-[46rem]:hidden">
                    <Link v-for="rental in rentals.data" :key="rental.ulid" :href="rentalDetailUrl(ADMIN_RENTALS_PATH, rental.ulid, 'detail')"
                        :aria-label="'Lihat transaksi ' + rental.receipt_number"
                        class="group grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-2 px-4 py-3 hover:bg-muted/40 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ring">
                        <div class="min-w-0 space-y-1.5">
                            <p class="font-mono text-xs text-muted-foreground [overflow-wrap:anywhere]" :title="'#' + rental.ulid">{{ rental.receipt_number }}</p>
                            <p class="text-sm font-medium">{{ formatCustomerRentalDate(rental.pickup_date) }} – {{ formatCustomerRentalDate(rental.due_date) }}</p>
                            <span :class="statusTone(rental.status)" class="inline-flex items-center gap-1.5 text-xs font-medium">
                                <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />{{ statusLabel(rental.status) }}
                            </span>
                        </div>
                        <div class="flex min-w-0 items-center gap-1.5">
                            <p class="max-w-[8rem] text-right text-sm font-semibold tabular-nums [overflow-wrap:anywhere]">{{ rupiah(rental.total_amount) }}</p><PaymentStatusBadge :status="rental.payment_status" /><p v-if="rental.balance_due > 0" class="text-xs text-muted-foreground">Sisa {{ rupiah(rental.balance_due) }}</p>
                            <ChevronRight class="size-4 shrink-0 text-muted-foreground group-hover:text-primary" aria-hidden="true" />
                        </div>
                    </Link>
                </div>
                <table class="hidden w-full table-fixed border-separate border-spacing-0 text-left text-sm @min-[46rem]:table">
                    <caption class="sr-only">Riwayat transaksi penyewaan pelanggan</caption>
                    <colgroup>
                        <col class="w-[21%]" /><col /><col class="w-[7.25rem]" /><col class="w-[9rem]" /><col class="w-[9rem]" />
                    </colgroup>
                    <thead class="sticky top-0 z-[2] bg-muted">
                        <tr class="text-xs text-muted-foreground">
                            <th scope="col" class="border-b px-4 py-3 font-medium">Kode transaksi</th>
                            <th scope="col" class="border-b px-4 py-3 font-medium">Periode sewa</th>
                            <th scope="col" class="border-b px-4 py-3 font-medium">Status</th>
                            <th scope="col" class="border-b px-4 py-3 text-right font-medium">Total transaksi</th>
                            <th scope="col" class="border-b px-4 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="rental in rentals.data" :key="rental.ulid" class="cursor-pointer transition-colors hover:bg-muted/40 focus-within:bg-muted/40 [&:not(:last-child)>*]:border-b" @click="followRowDetail">
                            <th scope="row" class="bg-transparent! px-4 py-3 text-left font-mono text-xs font-medium text-foreground! [overflow-wrap:anywhere]" :title="'#' + rental.ulid">{{ rental.receipt_number }}</th>
                            <td class="px-4 py-3 font-medium">{{ formatCustomerRentalDate(rental.pickup_date) }} – {{ formatCustomerRentalDate(rental.due_date) }}</td>
                            <td class="px-4 py-3">
                                <span :class="statusTone(rental.status)" class="inline-flex items-center gap-1.5 text-xs font-medium">
                                    <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />{{ statusLabel(rental.status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums [overflow-wrap:anywhere]">{{ rupiah(rental.total_amount) }}<div class="mt-1 flex flex-col items-end gap-1"><PaymentStatusBadge :status="rental.payment_status" /><span v-if="rental.balance_due > 0" class="text-xs font-normal text-muted-foreground">Sisa {{ rupiah(rental.balance_due) }}</span></div></td>
                            <td class="px-4 py-3 text-right">
                                <Link data-row-detail :href="rentalDetailUrl(ADMIN_RENTALS_PATH, rental.ulid, 'detail')" :aria-label="'Lihat transaksi ' + rental.receipt_number"
                                    class="inline-flex min-h-10 items-center justify-end gap-1 whitespace-nowrap rounded-sm text-sm font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring">
                                    Lihat detail <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </template>
            <div v-else class="flex flex-col items-center gap-2 px-4 py-9 text-center text-sm text-muted-foreground">
                <ReceiptText class="size-6 text-primary" aria-hidden="true" />
                <p>{{ rentals.total ? 'Tidak ada transaksi pada halaman ini.' : 'Belum ada transaksi penyewaan.' }}</p>
            </div>
        </ScrollRegion>
        <div class="border-t px-1">
            <PageControls :page="rentals" label="transaksi" page-key="rental_page" class="rounded-none! border-0! bg-transparent!" />
        </div>
    </section>
</template>
