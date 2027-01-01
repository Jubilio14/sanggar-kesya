<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { CalendarDays, ChevronRight, ClipboardList, History, UserRound, Wallet, PackageCheck, Pencil, XCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import RentalStatusBadge from './RentalStatusBadge.vue';
import PaymentStatusBadge from './PaymentStatusBadge.vue';
import RentalPaymentList from './RentalPaymentList.vue';
import RentalHistoryList from './RentalHistoryList.vue';
import ReceiptPrintButton from './ReceiptPrintButton.vue';
import { show as customerShow } from '@/routes/admin/customers';
import { formatRentalDate, formatRentalDateTime, type RentalDetail } from '@/lib/rentalManagement';
import { rupiah } from '@/lib/rentalPos';
const props = defineProps<{ detail: RentalDetail; canReturn: boolean }>();
const emit = defineEmits<{ action: [action: 'return' | 'settle' | 'edit' | 'cancel'] }>();
const page = usePage();
const r = computed(() => props.detail.rental);
const superadmin = computed(() => page.props.auth.user.is_superadmin);
const editable = computed(() => superadmin.value && r.value.status === 'active');
const units = computed(() => r.value.items.reduce((sum, item) => sum + item.quantity, 0));
const tab = ref<'summary' | 'payments' | 'history'>('summary');
const tabs = computed(() => [
    { key: 'summary' as const, label: 'Ringkasan', icon: ClipboardList },
    { key: 'payments' as const, label: 'Pembayaran (' + props.detail.payments.total + ')', icon: Wallet },
    { key: 'history' as const, label: 'Riwayat (' + props.detail.histories.total + ')', icon: History },
]);
</script>
<template>
    <div class="flex min-h-0 flex-col gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <RentalStatusBadge :status="r.status" />
            <PaymentStatusBadge v-if="r.status !== 'cancelled'" :status="r.payment_status" />
            <span v-if="r.returned_at" class="text-xs text-muted-foreground">Kembali {{ formatRentalDateTime(r.returned_at) }}</span>
        </div>
        <div class="flex shrink-0 flex-wrap gap-1 rounded-lg bg-muted p-1" role="group" aria-label="Bagian detail transaksi">
            <button v-for="t in tabs" :key="t.key" type="button" :aria-pressed="tab === t.key" :class="['flex min-h-9 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-xs font-medium sm:text-sm', tab === t.key ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground hover:text-foreground']" @click="tab = t.key"><component :is="t.icon" class="size-4 shrink-0" />{{ t.label }}</button>
        </div>
        <div class="kesya-scroll min-h-0 space-y-4 overflow-y-auto pr-1">
            <template v-if="tab === 'summary'">
                <div class="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2">
                    <div class="flex min-w-0 gap-3"><UserRound class="mt-0.5 size-5 shrink-0 text-primary" /><div class="min-w-0"><p class="text-xs text-muted-foreground">Pelanggan</p><p class="break-words font-semibold">{{ r.customer_snapshot.name }}</p><p class="text-sm text-muted-foreground">{{ r.customer_snapshot.phone || '—' }}</p><p v-if="r.customer_snapshot.institution_name" class="text-sm">{{ r.customer_snapshot.institution_name }} {{ r.customer_snapshot.institution_group_name ? '· ' + r.customer_snapshot.institution_group_name : '' }}</p><p v-if="r.picked_up_by_name" class="mt-1 text-xs">Pengambil: {{ r.picked_up_by_name }}</p><p v-if="r.returned_by_name" class="text-xs">Pengembali: {{ r.returned_by_name }}</p><Link v-if="superadmin && r.customer_snapshot.ulid" :href="customerShow({ customer: r.customer_snapshot.ulid })" class="inline-flex items-center text-xs font-medium text-primary">Data pelanggan <ChevronRight class="size-3" /></Link></div></div>
                    <div class="flex gap-3"><CalendarDays class="mt-0.5 size-5 shrink-0 text-primary" /><div class="grid flex-1 grid-cols-2 gap-3"><div><p class="text-xs text-muted-foreground">Tanggal sewa</p><p class="text-sm font-medium">{{ formatRentalDate(r.pickup_date) }}</p></div><div><p class="text-xs text-muted-foreground">Batas kembali</p><p class="text-sm font-medium">{{ formatRentalDate(r.due_date) }}</p></div><p class="col-span-2 text-xs text-muted-foreground">{{ r.billable_days }} hari · {{ r.pricing_mode === 'daily' ? 'Tarif harian (lama)' : r.pricing_mode === 'unit' ? 'Tarif per barang' : 'Tarif tetap (lama)' }}</p></div></div>
                    <div v-if="r.notes" class="border-t pt-3 sm:col-span-2"><p class="text-xs text-muted-foreground">Catatan transaksi</p><p class="whitespace-pre-wrap break-words text-sm">{{ r.notes }}</p></div>
                </div>
                <section class="rounded-xl border bg-card">
                    <div class="flex items-center justify-between border-b px-4 py-3"><h3 class="font-semibold">Barang disewa</h3><span class="text-xs text-muted-foreground">{{ units }} unit</span></div>
                    <div class="max-h-56 divide-y overflow-y-auto px-4">
                        <div v-for="item in r.items" :key="item.ulid" class="flex items-start justify-between gap-3 py-3">
                            <div class="min-w-0"><p class="break-words text-sm font-medium">{{ item.product_snapshot.name }} <span class="text-muted-foreground">× {{ item.quantity }}</span></p><p v-if="item.notes" class="whitespace-pre-wrap break-words text-xs text-muted-foreground">{{ item.notes }}</p><p class="mt-1 text-xs text-muted-foreground">{{ rupiah(item.unit_price) }}{{ r.pricing_mode === 'daily' ? '/hari × ' + r.billable_days + ' hari' : '/sewa' }}</p></div><p class="shrink-0 text-sm font-semibold tabular-nums">{{ rupiah(item.line_total) }}</p>
                        </div>
                    </div>
                    <div v-if="r.discount > 0" class="space-y-1 border-t px-4 py-3 text-sm"><div class="flex justify-between"><span class="text-muted-foreground">Subtotal</span><span>{{ rupiah(r.subtotal) }}</span></div><div class="flex justify-between"><span class="text-muted-foreground">Diskon</span><span>−{{ rupiah(r.discount) }}</span></div><p v-if="r.discount_reason" class="break-words text-xs text-muted-foreground">{{ r.discount_reason }}</p></div>
                </section>
                <section class="rounded-xl border bg-card p-4">
                    <div class="flex items-center justify-between gap-2"><h3 class="font-semibold">Pembayaran</h3><span v-if="r.payment_method_snapshot" class="text-xs text-muted-foreground">{{ r.payment_method_snapshot.name }} (awal)</span></div>
                    <div class="mt-3 grid grid-cols-1 gap-2 min-[400px]:grid-cols-3">
                        <div class="rounded-lg bg-primary/10 p-3"><p class="text-xs text-muted-foreground">Total sewa</p><p class="break-words text-base font-semibold text-primary sm:text-lg">{{ rupiah(r.total_amount) }}</p></div>
                        <div class="rounded-lg bg-muted/60 p-3"><p class="text-xs text-muted-foreground">Sudah dibayar</p><p class="break-words text-base font-semibold sm:text-lg">{{ rupiah(r.paid_amount) }}</p></div>
                        <div :class="['rounded-lg p-3', r.balance_due > 0 ? 'bg-amber-500/10 text-amber-700 dark:text-amber-400' : 'bg-muted/60']"><p class="text-xs">Sisa pembayaran</p><p class="break-words text-base font-semibold sm:text-lg">{{ rupiah(r.balance_due) }}</p></div>
                    </div>
                </section>
                <p v-if="r.status === 'cancelled'" class="rounded-lg bg-muted p-3 text-sm">Transaksi dibatalkan. {{ detail.payment_summary.net > 0 ? 'Pembayaran ' + rupiah(detail.payment_summary.net) + ' tetap tercatat sebagai penerimaan.' : 'Tidak ada saldo penerimaan.' }}</p>
                <section v-if="r.late_fee_settlement && (r.late_fee_snapshot?.late_fee_enabled || r.late_fee_settlement.assessed)" class="space-y-1 rounded-lg border p-3 text-sm"><h3 class="font-medium">Denda keterlambatan (kebijakan lama)</h3><p>{{ r.late_fee_settlement.days }} hari · Dihitung {{ rupiah(r.late_fee_settlement.assessed ?? 0) }} · Dibayar {{ rupiah(r.late_fee_settlement.paid) }}</p><p v-if="r.late_fee_settlement.waived">Dibebaskan {{ rupiah(r.late_fee_settlement.waived) }} · {{ r.late_fee_settlement.waiver_reason }}</p></section>
                <p v-if="r.status === 'active' && detail.return_block_reason" class="rounded-lg bg-muted p-3 text-sm">{{ detail.return_block_reason }}</p>
            </template>
            <RentalPaymentList v-else-if="tab === 'payments'" :summary="detail.payment_summary" :payments="detail.payments" />
            <RentalHistoryList v-else :histories="detail.histories" />
        </div>
        <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t pt-3">
            <div class="flex flex-wrap gap-2">
                <ReceiptPrintButton :key="r.ulid" :rental="r.ulid" variant="outline" size="sm" />
                <Button v-if="editable && r.pricing_mode !== 'fixed'" variant="outline" size="sm" @click="emit('action', 'edit')"><Pencil class="size-4" /> Edit</Button>
                <Button v-if="editable" variant="ghost" size="sm" class="text-destructive" @click="emit('action', 'cancel')"><XCircle class="size-4" /> Batalkan</Button>
            </div>
            <div v-if="r.status === 'active'" class="flex flex-wrap gap-2">
                <Button v-if="r.balance_due > 0" variant="outline" size="sm" @click="emit('action', 'settle')">Lunasi</Button>
                <Button v-if="canReturn" size="sm" @click="emit('action', 'return')"><PackageCheck class="size-4" /> Kembalikan barang</Button>
            </div>
        </div>
    </div>
</template>
