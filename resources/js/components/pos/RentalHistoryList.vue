<script setup lang="ts">
import PageControls from "@/components/shared/PageControls.vue";
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { rupiah, paymentStatusLabel } from "@/lib/rentalPos";
import {
    statusLabel,
    type HistoryEntry,
    type Pagination,
} from "@/lib/rentalManagement";
defineProps<{ histories: Pagination<HistoryEntry> }>();
const labels: Record<string, string> = {
    pickup_date: "Tanggal ambil",
    due_date: "Tanggal kembali",
    billable_days: "Durasi",
    picked_up_by_name: "Nama pengambil",
    returned_by_name: "Nama pengembali",
    items: "Barang",
    subtotal: "Subtotal",
    discount: "Diskon",
    discount_reason: "Alasan diskon",
    total_amount: "Total",
    status: "Status",
    notes: "Catatan",
    customer_snapshot: "Pelanggan",
    payment_method_snapshot: "Metode pembayaran",
    late_fee_snapshot: "Kebijakan denda",
    late_fee_settlement: "Penyelesaian denda",
    pricing_mode: "Tarif",
    stock_confirmed: "Pemeriksaan fisik dikonfirmasi",
    daily_rate: "Tarif default transaksi",
    refund_confirmed: "Refund dikonfirmasi",
    refund_amount: "Dana dikembalikan",
    no_refund_confirmed: "Pembatalan tanpa refund dikonfirmasi",
    retained_amount: "Pembayaran tetap diterima",
    returned_at: "Waktu pengembalian aktual",
    paid_at: "Waktu lunas",
    paid_amount: "Sudah dibayar",
    balance_due: "Sisa pembayaran",
    payment_status: "Status pembayaran",
    payment_delta: "Selisih pembayaran (+ masuk / − keluar)",
    payment_adjustment_method: "Metode koreksi / refund",
};
const actions: Record<string, string> = {
    created: "Transaksi dibuat",
    updated: "Transaksi diperbarui",
    cancelled: "Transaksi dibatalkan",
    returned: "Barang dikembalikan",
    settled: "Pembayaran dilunasi",
};
function changes(h: HistoryEntry) {
    return Object.keys(labels).filter(
        (k) =>
            JSON.stringify(h.before?.[k] ?? null) !==
            JSON.stringify(h.after?.[k] ?? null),
    );
}
function display(k: string, v: unknown): string {
    if (v === null || v === undefined || v === "") return "—";
    if (
        [
            "daily_rate",
            "subtotal",
            "discount",
            "total_amount",
            "refund_amount",
            "retained_amount",
            "payment_delta",
            "paid_amount",
            "balance_due",
        ].includes(k)
    )
        return rupiah(Number(v));
    if (k === "payment_status") return paymentStatusLabel(String(v));
    if (k === "status") return statusLabel(String(v));
    if (typeof v === "boolean") return v ? "Ya" : "Tidak";
    if (k === "items" && Array.isArray(v))
        return v
            .map(
                (i) =>
                    `${i.product_snapshot.name} × ${i.quantity} · ${rupiah(i.unit_price)} · total ${rupiah(i.line_total)}${i.notes ? " · " + i.notes : ""}`,
            )
            .join("\n");
    if (k === "late_fee_settlement" && typeof v === "object") {
        const fee = v as {
            days: number;
            assessed: number;
            paid: number;
            waived: number;
            waiver_reason: string | null;
            payment_method_snapshot: { name: string } | null;
        };
        return `Terlambat: ${fee.days} hari\nDenda: ${rupiah(fee.assessed)}\nDibayar: ${rupiah(fee.paid)}\nDibebaskan: ${rupiah(fee.waived)}${fee.waiver_reason ? `\nAlasan: ${fee.waiver_reason}` : ""}${fee.payment_method_snapshot ? `\nMetode: ${fee.payment_method_snapshot.name}` : ""}`;
    }
    if (typeof v === "object")
        return Object.entries(v)
            .map(([key, value]) => `${key}: ${String(value)}`)
            .join("\n");
    return String(v);
}
</script>
<template>
    <section class="space-y-3">
        <h2 class="font-semibold">Riwayat perubahan ({{ histories.total }})</h2>
        <ScrollRegion label="Riwayat" :reset-key="histories.current_page + ':' + histories.per_page"><div class="space-y-2"><article
            v-for="h in histories.data"
            :key="h.id"
            class="space-y-3 rounded-lg border p-4"
        >
            <div>
                <h3 class="font-medium">{{ actions[h.action] ?? h.action }}</h3>
                <p class="text-sm text-muted-foreground">
                    {{ h.actor.name }} ({{ h.actor.username }}) ·
                    {{
                        new Date(h.created_at).toLocaleString("id-ID", {
                            timeZone: "Asia/Jakarta",
                        })
                    }}
                    WIB
                </p>
                <p v-if="h.reason" class="mt-1 break-words text-sm">
                    Alasan: {{ h.reason }}
                </p>
            </div>
            <details class="text-sm">
                <summary class="cursor-pointer">
                    Lihat perubahan ({{ changes(h).length }})
                </summary>
                <div
                    v-for="k in changes(h)"
                    :key="k"
                    class="mt-2 space-y-1 border-t pt-2"
                >
                    <p class="font-medium">{{ labels[k] }}</p>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <div>
                            <p class="text-xs text-muted-foreground">Sebelum</p>
                            <p class="whitespace-pre-wrap break-words">
                                {{ display(k, h.before?.[k]) }}
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-muted-foreground">Sesudah</p>
                            <p class="whitespace-pre-wrap break-words">
                                {{ display(k, h.after?.[k]) }}
                            </p>
                        </div>
                    </div>
                </div>
            </details>
        </article></div></ScrollRegion>
        <PageControls :page="histories" label="riwayat" page-key="histories_page" />
    </section>
</template>
