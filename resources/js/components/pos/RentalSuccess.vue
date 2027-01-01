<script setup lang="ts">
import PaymentStatusBadge from "@/components/pos/PaymentStatusBadge.vue";
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { CheckCircle2 } from '@lucide/vue';
import ReceiptPrintButton from './ReceiptPrintButton.vue';
import { Link } from '@inertiajs/vue3';
import { show } from '@/routes/pos/rentals';
import { Button } from '@/components/ui/button';
import { rupiah, type RentalResult } from '@/lib/rentalPos';
defineProps<{ result: RentalResult }>();
const emit = defineEmits<{ next: [] }>();
</script>
<template>
    <section class="kesya-panel mx-auto max-w-2xl space-y-5 p-5 sm:p-7" role="status">
        <div>
        <CheckCircle2 v-if="result.status !== 'cancelled'" class="mb-3 size-9 text-green-700 dark:text-green-400" /><h2 class="text-xl font-semibold">{{ result.status === 'cancelled' ? 'Transaksi sebelumnya telah dibatalkan' : 'Transaksi tersimpan' }}</h2>
        <p class="mt-1 break-all text-xs text-muted-foreground">No. nota: {{ result.receipt_number }}</p>
        </div>
        <p class="break-words font-medium">{{ result.customer_snapshot.name }}</p><p v-if="result.customer_snapshot.institution_name" class="text-sm">{{ result.customer_snapshot.institution_name }} {{ result.customer_snapshot.institution_group_name ?? '' }}</p><p v-if="result.picked_up_by_name" class="text-sm">Pengambil: {{ result.picked_up_by_name }}</p>
        <p class="text-sm">{{ result.pickup_date }} sampai {{ result.due_date }}</p>
        <p class="text-sm text-muted-foreground">{{ result.pricing_mode === 'daily' ? `${result.billable_days} hari tarif sewa` : result.pricing_mode === 'unit' ? result.billable_days + ' hari · Tarif per barang' : 'Tarif tetap (transaksi lama)' }}</p>
        <ScrollRegion label="Rincian barang tersimpan" viewport-class="max-h-[min(38dvh,20rem)]" class="border-y py-2"><div class="space-y-2">
            <div v-for="line in result.items" :key="line.ulid" class="flex flex-wrap justify-between gap-2 text-sm">
            <div><p>{{ line.product_snapshot.name }} × {{ line.quantity }}</p><p v-if="line.notes" class="whitespace-pre-wrap break-words text-sm text-muted-foreground">{{ line.notes }}</p>
            <p class="text-xs text-muted-foreground">{{ rupiah(line.unit_price) }}{{ result.pricing_mode === 'daily' ? `/hari × ${result.billable_days} hari` : ' / sewa' }}</p></div>
            <span>{{ rupiah(line.line_total) }}</span>
            </div>
        </div></ScrollRegion>
        <div class="flex justify-between gap-2 text-sm"><span>Subtotal</span><span>{{ rupiah(result.subtotal) }}</span></div>
        <div class="flex justify-between gap-2 text-sm"><span>Diskon</span><span>{{ rupiah(result.discount) }}</span></div>
        <div class="flex justify-between gap-2 font-semibold"><span>Total</span><span>{{ rupiah(result.total_amount) }}</span></div>
        <div class="space-y-2 rounded-lg border bg-muted/30 p-3 text-sm"><div class="flex items-center justify-between gap-2"><span>Status pembayaran</span><PaymentStatusBadge :status="result.payment_status" /></div><div class="flex justify-between gap-2"><span>Dibayar</span><strong>{{ rupiah(result.paid_amount) }}</strong></div><div class="flex justify-between gap-2"><span>Sisa pembayaran</span><strong>{{ rupiah(result.balance_due) }}</strong></div><p v-if="result.payment_method_snapshot" class="text-xs text-muted-foreground">Metode: {{ result.payment_method_snapshot.name }}</p></div>
        <div v-if="result.initial_cash_tendered != null" class="space-y-2 rounded-lg border p-3 text-sm">
            <div class="flex justify-between gap-2"><span>Uang diberikan</span><strong>{{ rupiah(result.initial_cash_tendered) }}</strong></div>
            <div class="flex justify-between gap-2"><span>Kembalian</span><strong>{{ rupiah(result.initial_cash_change ?? 0) }}</strong></div>
        </div>
        <p class="text-xs text-muted-foreground">Ini kondisi transaksi yang tercatat di server; nominal pada transaksi dibatalkan adalah nominal historis.</p>
        <ReceiptPrintButton :key="result.ulid" :rental="result.ulid" :automatic="result.status === 'active'" class="w-full" />
        <Button as-child variant="outline" class="w-full"><Link :href="show({ rental: result.ulid })">Lihat detail transaksi</Link></Button>
        <Button type="button" variant="secondary" class="w-full" @click="emit('next')">Buat transaksi baru</Button>
    </section>
</template>
