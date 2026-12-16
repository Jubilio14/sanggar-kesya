<script setup lang="ts">
import { onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import { receipt, show } from '@/routes/pos/rentals';
import { Button } from '@/components/ui/button';
import { rupiah, type RentalResult } from '@/lib/rentalPos';
const props = defineProps<{ result: RentalResult }>();
onMounted(() => {
    try {
        const preferences = JSON.parse(localStorage.getItem('kesya.printer.v1') || '{}');
        if (preferences?.autoOpen === true && props.result.status === 'active') {
            window.location.assign(receipt({ rental: props.result.ulid }).url);
        }
    } catch { /* Storage unavailable: retain manual print button. */ }
});
const emit = defineEmits<{ next: [] }>();
</script>
<template>
    <section class="mx-auto max-w-2xl space-y-4 rounded-lg border p-5" role="status">
        <div>
        <h2 class="text-lg font-semibold text-green-700 dark:text-green-400">{{ result.status === 'cancelled' ? 'Transaksi sebelumnya telah dibatalkan' : 'Transaksi tersimpan' }}</h2>
        <p class="mt-1 break-all text-xs text-muted-foreground">Referensi: {{ result.ulid }}</p>
        </div>
        <p class="break-words font-medium">{{ result.customer_snapshot.name }}</p>
        <p class="text-sm">{{ result.pickup_date }} sampai {{ result.due_date }}</p>
        <p class="text-sm text-muted-foreground">{{ result.pricing_mode === 'daily' ? `${result.billable_days} hari tarif sewa` : 'Tarif tetap (transaksi lama)' }}</p>
        <div class="space-y-2 border-y py-3">
            <div v-for="line in result.items" :key="line.product_snapshot.ulid" class="flex flex-wrap justify-between gap-2 text-sm">
            <div><p>{{ line.product_snapshot.name }} × {{ line.quantity }}</p>
            <p class="text-xs text-muted-foreground">{{ rupiah(line.unit_price) }}{{ result.pricing_mode === 'daily' ? `/hari × ${result.billable_days} hari` : ' / sewa' }}</p></div>
            <span>{{ rupiah(line.line_total) }}</span>
            </div>
        </div>
        <div class="flex justify-between gap-2 text-sm"><span>Subtotal</span><span>{{ rupiah(result.subtotal) }}</span></div>
        <div class="flex justify-between gap-2 text-sm"><span>Diskon</span><span>{{ rupiah(result.discount) }}</span></div>
        <div class="flex justify-between gap-2 font-semibold"><span>Total</span><span>{{ rupiah(result.total_amount) }}</span></div>
        <p class="text-sm text-muted-foreground">Pembayaran: {{ result.payment_method_snapshot?.name ?? 'Tidak diperlukan' }}</p>
        <p class="text-xs text-muted-foreground">Ini kondisi transaksi yang tercatat di server; nominal pada transaksi dibatalkan adalah nominal historis.</p>
        <Button as-child class="w-full"><a :href="receipt({ rental: result.ulid }).url" target="_blank" rel="noopener noreferrer">Cetak nota / PDF</a></Button>
        <Button as-child variant="outline" class="w-full"><Link :href="show({ rental: result.ulid })">Lihat detail transaksi</Link></Button>
        <Button type="button" class="w-full" @click="emit('next')">Buat transaksi baru</Button>
    </section>
</template>
