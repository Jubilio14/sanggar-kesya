<script setup lang="ts">
import { Head, Link, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import { Button } from "@/components/ui/button";
import RentalReturnDialog from "@/components/pos/RentalReturnDialog.vue";
import RentalEditDialog from "@/components/pos/RentalEditDialog.vue";
import RentalCancelDialog from "@/components/pos/RentalCancelDialog.vue";
import RentalPaymentList from "@/components/pos/RentalPaymentList.vue";
import RentalHistoryList from "@/components/pos/RentalHistoryList.vue";
import { index } from "@/routes/pos/rentals";
import { show as customerShow } from "@/routes/admin/customers";
import { history as productHistory } from "@/routes/admin/products";
import { rupiah, type PaymentMethod } from "@/lib/rentalPos";
import {
    statusLabel,
    type ManagedRental,
    type HistoryEntry,
    type Pagination,
    type PaymentSummary,
    type RentalPaymentEntry,
    type LateFeeQuote,
} from "@/lib/rentalManagement";
const props = defineProps<{
    rental: ManagedRental;
    return_block_reason: string | null;
    late_fee_quote: LateFeeQuote | null;
    histories: Pagination<HistoryEntry>;
    payment_summary: PaymentSummary;
    payments: Pagination<RentalPaymentEntry>;
    payment_methods: PaymentMethod[];
}>();
const page = usePage();
const isSuperadmin = computed(() => page.props.auth.user.is_superadmin);
const editable = computed(
    () => isSuperadmin.value && props.rental.status === "active",
);
const returnOpen = ref(false);
const editOpen = ref(false);
const cancelOpen = ref(false);
</script>
<template>
    <Head title="Detail transaksi" />
    <main class="mx-auto max-w-5xl space-y-4">
        <Button as-child variant="outline"
            ><Link :href="index()">Kembali ke transaksi</Link></Button
        >
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold">Detail transaksi</h1>
                <p class="break-all text-xs text-muted-foreground">
                    #{{ rental.ulid }}
                </p>
                <p class="mt-1 font-medium">{{ statusLabel(rental.status) }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="rental.status === 'active'"
                    :disabled="!!return_block_reason"
                    @click="returnOpen = true"
                    >Kembalikan barang</Button
                ><template v-if="editable"
                    ><Button
                        v-if="rental.pricing_mode === 'daily'"
                        variant="outline"
                        @click="editOpen = true"
                        >Edit transaksi</Button
                    ><Button variant="destructive" @click="cancelOpen = true"
                        >Batalkan</Button
                    ></template
                >
            </div>
        </header>
        <p
            v-if="rental.status === 'active' && return_block_reason"
            class="rounded-md border p-3 text-sm"
        >
            {{ return_block_reason }}
        </p>
        <p v-if="rental.returned_at" class="rounded-md border p-3 text-sm">
            Barang dikembalikan:
            {{
                new Date(rental.returned_at).toLocaleString("id-ID", {
                    timeZone: "Asia/Jakarta",
                })
            }}
            WIB
        </p>
        <p
            v-if="rental.status === 'cancelled'"
            class="rounded-md border p-3 text-sm"
        >
            Transaksi dibatalkan. Nominal historis tetap dipertahankan, bukan
            pendapatan aktif.
        </p>
        <section class="grid gap-3 rounded-lg border p-4 sm:grid-cols-2">
            <div>
                <p class="text-sm text-muted-foreground">Customer</p>
                <p class="break-words font-medium">
                    {{ rental.customer_snapshot.name }}
                </p>
                <p>{{ rental.customer_snapshot.phone }}</p>
                <Link
                    v-if="isSuperadmin && rental.customer_snapshot.ulid"
                    :href="
                        customerShow({
                            customer: rental.customer_snapshot.ulid,
                        })
                    "
                    class="text-sm underline underline-offset-4"
                    >Lihat master customer</Link
                >
            </div>
            <div>
                <p class="text-sm text-muted-foreground">Tanggal sewa</p>
                <p>{{ rental.pickup_date }} – {{ rental.due_date }}</p>
                <p class="text-sm">
                    {{ rental.billable_days }} hari ·
                    {{
                        rental.pricing_mode === "daily"
                            ? "Tarif harian"
                            : "Tarif tetap (lama)"
                    }}
                </p>
            </div>
            <div>
                <p class="text-sm text-muted-foreground">
                    Metode pembayaran pertama
                </p>
                <p>
                    {{
                        rental.payment_method_snapshot?.name ??
                        "Tidak diperlukan"
                    }}
                </p>
            </div>
            <div>
                <p class="text-sm text-muted-foreground">Denda keterlambatan</p>
                <p>
                    {{
                        rental.late_fee_snapshot?.late_fee_enabled
                            ? `${rupiah(rental.late_fee_snapshot.late_fee_rate)} / ${rental.late_fee_snapshot.late_fee_mode === "item" ? "unit / hari" : "transaksi / hari"}`
                            : "Nonaktif / belum ada kebijakan"
                    }}
                </p>
            </div>
            <div class="sm:col-span-2">
                <p class="text-sm text-muted-foreground">Catatan</p>
                <p class="whitespace-pre-wrap break-words">
                    {{ rental.notes || "—" }}
                </p>
            </div>
        </section>
        <section class="space-y-3 rounded-lg border p-4">
            <h2 class="font-semibold">Barang dan harga</h2>
            <div
                v-for="item in rental.items"
                :key="item.product_snapshot.ulid"
                class="flex flex-wrap justify-between gap-2 border-b pb-2 text-sm"
            >
                <div>
                    <p>
                        {{ item.product_snapshot.name }} × {{ item.quantity }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ rupiah(item.unit_price)
                        }}{{
                            rental.pricing_mode === "daily"
                                ? `/hari × ${rental.billable_days} hari`
                                : " / sewa"
                        }}
                    </p>
                    <Link
                        v-if="isSuperadmin && item.product_snapshot.ulid"
                        :href="
                            productHistory({
                                product: item.product_snapshot.ulid,
                            })
                        "
                        class="text-xs underline underline-offset-4"
                        >Riwayat barang</Link
                    >
                </div>
                <span>{{ rupiah(item.line_total) }}</span>
            </div>
            <div class="flex justify-between text-sm">
                <span>Subtotal</span><span>{{ rupiah(rental.subtotal) }}</span>
            </div>
            <div class="flex justify-between text-sm">
                <span>Diskon</span><span>{{ rupiah(rental.discount) }}</span>
            </div>
            <p
                v-if="rental.discount_reason"
                class="text-sm text-muted-foreground"
            >
                Alasan: {{ rental.discount_reason }}
            </p>
            <div class="flex justify-between font-semibold">
                <span>Total transaksi</span
                ><span>{{ rupiah(rental.total_amount) }}</span>
            </div>
        </section>
        <section
            v-if="rental.late_fee_settlement"
            class="space-y-2 rounded-lg border p-4 text-sm"
        >
            <h2 class="font-semibold">Penyelesaian denda keterlambatan</h2>
            <p>Terlambat: {{ rental.late_fee_settlement.days }} hari</p>
            <p>
                Denda dihitung:
                {{ rupiah(rental.late_fee_settlement.assessed ?? 0) }}
            </p>
            <p>Denda dibayar: {{ rupiah(rental.late_fee_settlement.paid) }}</p>
            <p v-if="rental.late_fee_settlement.waived">
                Denda dibebaskan:
                {{ rupiah(rental.late_fee_settlement.waived) }} ·
                {{ rental.late_fee_settlement.waiver_reason }}
            </p>
            <p v-if="rental.late_fee_settlement.payment_method_snapshot">
                Metode:
                {{ rental.late_fee_settlement.payment_method_snapshot.name }}
            </p>
        </section>
        <RentalReturnDialog
            v-if="
                rental.status === 'active' &&
                !return_block_reason &&
                late_fee_quote
            "
            v-model:open="returnOpen"
            :rental="rental"
            :quote="late_fee_quote"
            :payment-methods="payment_methods"
            :can-waive="isSuperadmin"
        /><RentalPaymentList
            :summary="payment_summary"
            :payments="payments"
        /><RentalHistoryList :histories="histories" /><RentalEditDialog
            v-if="editable && rental.pricing_mode === 'daily'"
            v-model:open="editOpen"
            :rental="rental"
            :payment-methods="payment_methods"
        /><RentalCancelDialog
            v-if="editable"
            v-model:open="cancelOpen"
            :rental="rental"
            :payment-methods="payment_methods"
        />
    </main>
</template>
