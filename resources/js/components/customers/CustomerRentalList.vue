<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/pos/rentals';
import { rupiah } from '@/lib/rentalPos';
import { statusLabel, type Pagination, type RentalSummary } from '@/lib/rentalManagement';

defineProps<{ rentals: Pagination<RentalSummary> }>();
</script>

<template>
    <section class="space-y-3 rounded-lg border p-4">
        <div>
            <h2 class="font-semibold">Riwayat penyewaan ({{ rentals.total }})</h2>
            <p class="text-sm text-muted-foreground">Seluruh transaksi, termasuk yang dibatalkan. Nominal merupakan total transaksi, bukan penerimaan bersih.</p>
        </div>
        <p v-if="!rentals.data.length" class="text-sm text-muted-foreground">Belum ada transaksi penyewaan.</p>
        <Link v-for="rental in rentals.data" :key="rental.ulid" :href="show({ rental: rental.ulid })"
            class="flex cursor-pointer flex-wrap items-center justify-between gap-3 rounded-md border p-3 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring">
            <div class="min-w-0 flex-1 space-y-1">
                <p class="break-all text-xs text-muted-foreground">#{{ rental.ulid }}</p>
                <p class="break-words font-medium">{{ rental.customer_snapshot.name }}</p>
                <p class="text-sm text-muted-foreground">{{ rental.pickup_date }} – {{ rental.due_date }}</p>
                <p class="text-sm">{{ statusLabel(rental.status) }}</p>
            </div>
            <div class="text-right">
                <p class="font-medium">{{ rupiah(rental.total_amount) }}</p>
                <p class="text-xs text-muted-foreground">Lihat transaksi</p>
            </div>
        </Link>
        <div v-if="rentals.last_page > 1" class="flex flex-wrap items-center gap-2">
            <Button v-if="rentals.prev_page_url" as-child variant="outline"><Link :href="rentals.prev_page_url" preserve-scroll>Sebelumnya</Link></Button>
            <span class="text-sm text-muted-foreground">{{ rentals.current_page }} / {{ rentals.last_page }}</span>
            <Button v-if="rentals.next_page_url" as-child variant="outline"><Link :href="rentals.next_page_url" preserve-scroll>Berikutnya</Link></Button>
        </div>
    </section>
</template>
