<script setup lang="ts">
import PaymentStatusBadge from './PaymentStatusBadge.vue';
import CashTender from "@/components/pos/CashTender.vue";
import FilterSelect from "@/components/shared/FilterSelect.vue";
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { computed, ref, watch } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import { toast } from "vue-sonner";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { store } from "@/actions/App/Http/Controllers/Pos/RentalReturnController";
import type { ManagedRental, LateFeeQuote } from "@/lib/rentalManagement";
import { cashQuote, rupiah, type PaymentMethod } from "@/lib/rentalPos";

import { rentalActionUrl, formatRentalDate } from '@/lib/rentalManagement';
const props = defineProps<{
    rental: ManagedRental;
    quote: LateFeeQuote;
    paymentMethods: PaymentMethod[];
    canWaive: boolean;
    showDetailLink?: boolean;
}>();
const page = usePage();
const emit = defineEmits<{ details: [] }>();
const open = defineModel<boolean>("open", { required: true });
const checked = ref<string[]>([]);
const totalUnits = computed(() => props.rental.items.reduce((sum, item) => sum + item.quantity, 0));
const checkedUnits = computed(() => props.rental.items.reduce((sum, item) => sum + (checked.value.includes(item.ulid) ? item.quantity : 0), 0));
const form = useForm({
    returned_by_name: '',
    revision: 0,
    items: [] as { item_ulid: string; quantity: number }[],
    stock_confirmed: false,
    reason: "",
    expected_late_fee: 0 as number | null,
    late_fee_action: null as "pay" | "waive" | null,
    late_fee_waiver_reason: "",
    payment_method: null as string | null,
    payment_confirmed: false,
    expected_balance: null as number | null,
    settlement_method: null as string | null,
    settlement_confirmed: false,
    settlement_cash_tendered: "" as number | string,
});
const needsSettlement = computed(() => props.rental.balance_due > 0);
const settlementReady = computed(() => !needsSettlement.value || (form.expected_balance === props.rental.balance_due && !!form.settlement_method && form.settlement_confirmed && (form.settlement_method !== "cash" || cashQuote(props.rental.balance_due, form.settlement_cash_tendered).valid)));
watch(() => form.settlement_method, () => { form.settlement_confirmed = false; form.settlement_cash_tendered = ""; });
watch(() => form.settlement_cash_tendered, () => { form.settlement_confirmed = false; });
const feeDue = computed(() => (props.quote.assessed ?? 0) > 0);
const feeReady = computed(
    () =>
        !props.quote.error &&
        form.expected_late_fee === props.quote.assessed &&
        (!feeDue.value ||
            (form.late_fee_action === "pay"
                ? !!form.payment_method && form.payment_confirmed
                : form.late_fee_action === "waive" &&
                  props.canWaive &&
                  !!form.late_fee_waiver_reason.trim())),
);
function resetFee() {
    form.expected_late_fee = props.quote.assessed;
    form.late_fee_action = feeDue.value ? "pay" : null;
    form.payment_confirmed = false;
    form.payment_method = null;
    form.late_fee_waiver_reason = "";
}
const allChecked = computed(
    () =>
        props.rental.items.length > 0 &&
        props.rental.items.every((i) =>
            checked.value.includes(i.ulid),
        ),
);
watch(open, (value) => {
    if (value) {
        form.reset();
        form.clearErrors();
        checked.value = [];
        form.revision = props.rental.revision;
        resetFee();
        form.expected_balance = needsSettlement.value ? props.rental.balance_due : null;
    }
}, { immediate: true });
watch(
    () => props.quote.assessed,
    () => {
        if (open.value) resetFee();
    },
);
watch(
    () => [form.late_fee_action, form.payment_method],
    () => {
        form.payment_confirmed = false;
    },
);
function submit() {
    if (
        form.processing ||
        !allChecked.value ||
        !form.returned_by_name.trim() || !feeReady.value || !settlementReady.value || form.revision !== props.rental.revision
    )
        return;
    form.stock_confirmed = true;
    form.items = props.rental.items
        .filter((i) => checked.value.includes(i.ulid))
        .map((i) => ({
            item_ulid: i.ulid,
            quantity: i.quantity,
        }));
    form.transform(data => ({ ...data, settlement_cash_tendered: needsSettlement.value && data.settlement_method === "cash" ? Number(data.settlement_cash_tendered) : null })).post(rentalActionUrl(store({ rental: props.rental.ulid }).url, page.url), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
        onError: () =>
            toast.error("Pengembalian gagal. Periksa pesan validasi."),
    });
}
</script>
<template>
    <Dialog
        :open="open"
        @update:open="
            (v) => {
                if (!form.processing) open = v;
            }
        "
    >
        <DialogContent class="flex flex-col overflow-hidden max-h-[92dvh] sm:max-w-xl">
            <DialogHeader class="shrink-0"
                ><DialogTitle>Pengembalian barang</DialogTitle
                ><DialogDescription
                    >{{ rental.receipt_number }}</DialogDescription
                ></DialogHeader
            >
            <form class="flex min-h-0 flex-col gap-3" @submit.prevent="submit"><ScrollRegion label="Isi form kasir" viewport-class="min-h-0"><div class="space-y-4 p-0.5">
                <section class="space-y-3 rounded-xl border bg-muted/30 p-3">
                    <div class="flex items-start justify-between gap-2"><div><p class="font-semibold">{{ rental.customer_snapshot.name }}</p><p class="text-xs text-muted-foreground">{{ rental.customer_snapshot.phone }}</p></div><div class="shrink-0 text-right"><PaymentStatusBadge :status="rental.payment_status" /><p class="mt-1 text-sm font-semibold">{{ rupiah(rental.total_amount) }}</p></div></div>
                    <div class="grid grid-cols-2 gap-3 border-t pt-3 text-sm"><div><p class="text-xs text-muted-foreground">Tanggal sewa</p><p class="font-medium">{{ formatRentalDate(rental.pickup_date) }}</p></div><div><p class="text-xs text-muted-foreground">Batas kembali</p><p class="font-medium">{{ formatRentalDate(rental.due_date) }}</p></div><div><p class="text-xs text-muted-foreground">Tanggal pengembalian</p><p class="font-medium">{{ formatRentalDate(quote.as_of_date) }}</p></div><div><p class="text-xs text-muted-foreground">Status waktu</p><p :class="quote.days > 0 ? 'font-medium text-amber-700 dark:text-amber-400' : 'font-medium text-emerald-700 dark:text-emerald-400'">{{ quote.days > 0 ? 'Terlambat ' + quote.days + ' hari' : 'Tidak terlambat' }}</p></div></div>
                    <Button v-if="showDetailLink" type="button" variant="ghost" size="sm" class="px-0 text-primary" :disabled="form.processing" @click="emit('details')">Lihat detail transaksi</Button>
                </section>
                <div class="space-y-2"><Label required for="return-person">Nama pengembali barang</Label><input id="return-person" v-model="form.returned_by_name" :disabled="form.processing" required maxlength="160" class="h-10 w-full rounded-md border bg-background px-3 text-sm" placeholder="Nama orang yang mengembalikan" /></div><div class="flex flex-wrap items-center justify-between gap-2"><div><p class="font-semibold">Periksa barang</p><p class="text-xs text-muted-foreground">Centang setelah barang dan jumlah diperiksa.</p></div><Button type="button" variant="outline" size="sm" :disabled="form.processing" @click="checked = allChecked ? [] : rental.items.map(item => item.ulid)">{{ allChecked ? 'Hapus centang' : 'Centang semua' }}</Button></div>
                <ScrollRegion label="Checklist barang" viewport-class="max-h-[min(30dvh,15rem)]" class="rounded-md border"><div class="space-y-2 p-2">
                    <label
                        v-for="item in rental.items"
                        :key="item.ulid"
                        class="flex cursor-pointer items-center gap-3 rounded-md border bg-card p-3 text-sm transition-colors has-[:checked]:border-primary has-[:checked]:bg-accent/50"
                    >
                        <input
                            v-model="checked"
                            class="size-5 shrink-0 accent-primary"
                            type="checkbox"
                            :value="item.ulid"
                            :disabled="form.processing"
                        />
                        <span class="min-w-0 flex-1 break-words">{{ item.product_snapshot.name }}
                            <span v-if="item.notes" class="block whitespace-pre-wrap text-xs text-muted-foreground">{{ item.notes }}</span>
                        </span
                        ><strong>{{ item.quantity }} unit</strong>
                    </label>
                </div></ScrollRegion>
                <div class="space-y-2"><progress class="h-2 w-full overflow-hidden rounded-full accent-primary" :value="checkedUnits" :max="totalUnits || 1" aria-label="Progres pemeriksaan barang" /><p class="text-xs text-muted-foreground">{{ checkedUnits }} dari {{ totalUnits }} unit diperiksa.</p></div>
                <div class="space-y-2">
                    <Label for="return-note">Catatan pengembalian (opsional)</Label
                    ><textarea
                        id="return-note"
                        v-model="form.reason"
                        maxlength="500"
                        rows="2"
                        :disabled="form.processing"
                        class="w-full rounded-md border bg-background p-2 text-sm"
                    />
                </div>
                <section v-if="needsSettlement" class="space-y-3 rounded-xl border border-amber-600/30 bg-amber-500/5 p-3 text-sm">
                    <p class="font-semibold">Pelunasan wajib sebelum pengembalian</p>
                    <div class="flex justify-between gap-2"><span>Total sewa</span><span>{{ rupiah(rental.total_amount) }}</span></div>
                    <div class="flex justify-between gap-2"><span>Sudah dibayar</span><span>{{ rupiah(rental.paid_amount) }}</span></div>
                    <div class="flex justify-between gap-2 border-t pt-2 font-semibold"><span>Sisa pembayaran</span><span class="text-lg">{{ rupiah(rental.balance_due) }}</span></div>
                    <div class="space-y-1.5"><Label for="return-settlement-method" required>Metode pelunasan</Label><FilterSelect id="return-settlement-method" :model-value="form.settlement_method ?? ''" @update:model-value="form.settlement_method = $event || null" label="Metode pelunasan" :options="paymentMethods.map(m => ({ value: m.code, label: m.name }))" :disabled="form.processing" /></div>
                    <CashTender v-if="form.settlement_method === 'cash'" id="return-cash" v-model="form.settlement_cash_tendered" :amount="rental.balance_due" :disabled="form.processing" />
                    <p v-if="!paymentMethods.length" class="text-destructive">Belum ada metode pembayaran aktif.</p>
                    <label class="flex cursor-pointer items-start gap-2"><input v-model="form.settlement_confirmed" type="checkbox" required :disabled="form.processing" class="mt-1 accent-primary" /><span>Sisa pembayaran {{ rupiah(rental.balance_due) }} sudah diterima. <span class="text-destructive">*</span></span></label>
                </section>
                <section v-if="quote.enabled || quote.error" class="space-y-3 rounded-md border p-3 text-sm">
                    <p class="font-medium">Denda keterlambatan</p>
                    <p>
                        {{ quote.days }} hari terlambat ·
                        {{
                            quote.enabled
                                ? `${rupiah(quote.rate)} / ${quote.mode === "item" ? "unit / hari" : "transaksi / hari"}`
                                : "Denda nonaktif"
                        }}
                    </p>
                    <p v-if="quote.mode === 'item' && quote.enabled">
                        Jumlah unit: {{ quote.units }}
                    </p>
                    <p v-if="quote.error" class="text-destructive">
                        {{ quote.error }}
                    </p>
                    <p v-else class="font-semibold">
                        Total denda: {{ rupiah(quote.assessed ?? 0) }}
                    </p>
                    <template v-if="feeDue">
                        <div class="space-y-1">
                            <Label for="late-action" required
                                >Penyelesaian denda</Label
                            ><select
                                id="late-action"
                                v-model="form.late_fee_action"
                                :disabled="form.processing"
                                class="w-full rounded-md border bg-background p-2"
                            >
                                <option value="pay">Bayar denda</option>
                                <option v-if="canWaive" value="waive">
                                    Bebaskan denda
                                </option>
                            </select>
                        </div>
                        <template v-if="form.late_fee_action === 'pay'">
                            <div class="space-y-1">
                                <Label for="late-method" required
                                    >Metode pembayaran</Label
                                ><select
                                    id="late-method"
                                    v-model="form.payment_method"
                                    required
                                    :disabled="form.processing"
                                    class="w-full rounded-md border bg-background p-2"
                                >
                                    <option :value="null" disabled>
                                        Pilih metode
                                    </option>
                                    <option
                                        v-for="method in paymentMethods"
                                        :key="method.code"
                                        :value="method.code"
                                    >
                                        {{ method.name }}
                                    </option>
                                </select>
                            </div>
                            <label class="flex cursor-pointer items-start gap-2"
                                ><input
                                    v-model="form.payment_confirmed"
                                    type="checkbox"
                                    required
                                    :disabled="form.processing"
                                /><span
                                    >Pembayaran denda sudah diterima secara
                                    manual.
                                    <span class="text-destructive"
                                        >*</span
                                    ></span
                                ></label
                            >
                        </template>
                        <div v-else class="space-y-1">
                            <Label for="waiver-reason" required
                                >Alasan pembebasan denda</Label
                            ><textarea
                                id="waiver-reason"
                                v-model="form.late_fee_waiver_reason"
                                required
                                maxlength="500"
                                rows="2"
                                :disabled="form.processing"
                                class="w-full rounded-md border bg-background p-2"
                            />
                        </div>
                    </template>
                </section>
                <p v-if="form.revision !== rental.revision" role="alert" class="text-sm text-destructive">Transaksi berubah. Tutup dan buka lagi untuk memeriksa data terbaru.</p>
                <ul
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="space-y-1 text-sm text-destructive"
                >
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                </div></ScrollRegion><p class="shrink-0 text-xs text-muted-foreground">Konfirmasi berarti seluruh barang telah kembali. Waktu aktual dicatat otomatis.</p><DialogFooter class="shrink-0"
                    ><Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="open = false"
                        >Batal</Button
                    ><Button
                        type="submit"
                        :disabled="
                            form.processing ||
                            !allChecked ||
                            !form.returned_by_name.trim() || !feeReady || !settlementReady || form.revision !== rental.revision
                        "
                        >{{ needsSettlement ? "Lunasi & kembalikan" : "Konfirmasi pengembalian" }}</Button
                    ></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
