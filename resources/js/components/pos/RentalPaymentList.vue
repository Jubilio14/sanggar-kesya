<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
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
    initial: "Pelunasan awal",
    additional: "Pembayaran tambahan",
    refund: "Refund koreksi",
    cancellation_refund: "Refund pembatalan",
    late_fee: "Pembayaran denda keterlambatan",
};
</script>
<template>
    <section class="space-y-3 rounded-lg border p-4">
        <h2 class="font-semibold">Riwayat pembayaran ({{ payments.total }})</h2>
        <div class="grid gap-2 sm:grid-cols-3">
            <div class="rounded-md border p-3">
                <p class="text-sm text-muted-foreground">Uang masuk</p>
                <p class="font-semibold">{{ rupiah(summary.received) }}</p>
            </div>
            <div class="rounded-md border p-3">
                <p class="text-sm text-muted-foreground">Refund</p>
                <p class="font-semibold">{{ rupiah(summary.refunded) }}</p>
            </div>
            <div class="rounded-md border p-3">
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
        <article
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
            <p class="break-words">{{ p.reason }}</p>
            <p v-if="p.imported" class="text-xs text-muted-foreground">
                Diimpor dari catatan transaksi lama.
            </p>
        </article>
        <div class="flex gap-2">
            <Button
                v-if="payments.prev_page_url"
                as-child
                variant="outline"
                size="sm"
                ><Link :href="payments.prev_page_url" preserve-scroll
                    >Sebelumnya</Link
                ></Button
            ><Button
                v-if="payments.next_page_url"
                as-child
                variant="outline"
                size="sm"
                ><Link :href="payments.next_page_url" preserve-scroll
                    >Berikutnya</Link
                ></Button
            >
        </div>
        <p class="text-xs text-muted-foreground">
            Pencatatan manual; tidak memproses transfer atau pengembalian dana
            secara otomatis.
        </p>
    </section>
</template>
