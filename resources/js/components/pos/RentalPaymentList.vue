<script setup lang="ts">
import PageControls from "@/components/shared/PageControls.vue";
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { rupiah } from "@/lib/rentalPos";
import type {
    Pagination,
    PaymentSummary,
    RentalPaymentEntry,
} from "@/lib/rentalManagement";
defineProps<{
    summary: PaymentSummary;
    payments: Pagination<RentalPaymentEntry>;
}>();
const labels: Record<string, string> = {
    initial: "Lunas",
    deposit: "DP",
    settlement: "Pelunasan",
    additional: "Pembayaran tambahan",
    refund: "Refund koreksi",
    cancellation_refund: "Refund pembatalan (lama)",
    late_fee: "Pembayaran denda keterlambatan",
};
</script>
<template>
    <section class="space-y-3 rounded-lg border p-4">
        <h2 class="font-semibold">Riwayat pembayaran ({{ payments.total }})</h2>
        <div class="grid gap-2" :class="summary.refunded > 0 ? 'sm:grid-cols-3' : 'sm:grid-cols-1'">
            <div class="rounded-md border p-3">
                <p class="text-sm text-muted-foreground">{{ summary.refunded > 0 ? 'Uang masuk' : 'Total dibayar' }}</p>
                <p class="font-semibold">{{ rupiah(summary.received) }}</p>
            </div>
            <div v-if="summary.refunded > 0" class="rounded-md border p-3">
                <p class="text-sm text-muted-foreground">Refund</p>
                <p class="font-semibold">{{ rupiah(summary.refunded) }}</p>
            </div>
            <div v-if="summary.refunded > 0" class="rounded-md border p-3">
                <p class="text-sm text-muted-foreground">Penerimaan bersih</p>
                <p class="font-semibold">{{ rupiah(summary.net) }}</p>
            </div>
        </div>
        <p
            v-if="summary.late_fee_received > 0"
            class="text-sm text-muted-foreground"
        >
            Termasuk penerimaan denda: {{ rupiah(summary.late_fee_received) }}
        </p>
        <p v-if="!payments.data.length" class="text-sm text-muted-foreground">
            Belum ada pergerakan uang.
        </p>
        <ScrollRegion label="Pembayaran" :reset-key="payments.current_page + ':' + payments.per_page"><div class="space-y-2"><article
            v-for="p in payments.data"
            :key="p.ulid"
            class="space-y-1 border-t pt-3 text-sm"
        >
            <div class="flex flex-wrap justify-between gap-2">
                <p class="font-medium">{{ labels[p.kind] ?? p.kind }}</p>
                <span :class="p.amount < 0 ? 'text-destructive' : ''"
                    >{{ p.amount < 0 ? "−" : "+"
                    }}{{ rupiah(Math.abs(p.amount)) }}</span
                >
            </div>
            <p class="text-muted-foreground">
                {{ p.payment_method_snapshot?.name ?? "Metode tidak tercatat" }}
                · {{ p.actor_snapshot.name }} ({{ p.actor_snapshot.username }})
                ·
                {{
                    new Date(p.created_at).toLocaleString("id-ID", {
                        timeZone: "Asia/Jakarta",
                    })
                }}
                WIB
            </p>
            <div v-if="p.cash_tendered != null" class="flex flex-wrap gap-x-5 gap-y-1 text-xs">
                <span>Uang diberikan: {{ rupiah(p.cash_tendered) }}</span><span>Kembalian: {{ rupiah(p.cash_change ?? 0) }}</span>
            </div>
            <p v-if="p.reason" class="break-words">{{ p.reason }}</p>
            <p v-if="p.imported" class="text-xs text-muted-foreground">
                Diimpor dari catatan transaksi lama.
            </p>
        </article></div></ScrollRegion>
        <PageControls :page="payments" label="pembayaran" page-key="payments_page" />
        <p class="text-xs text-muted-foreground">
            Pencatatan manual; tidak memproses transfer atau pengembalian dana
            secara otomatis.
        </p>
    </section>
</template>
