<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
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
import { rupiah, type PaymentMethod } from "@/lib/rentalPos";

const props = defineProps<{
    rental: ManagedRental;
    quote: LateFeeQuote;
    paymentMethods: PaymentMethod[];
    canWaive: boolean;
}>();
const open = defineModel<boolean>("open", { required: true });
const checked = ref<string[]>([]);
const form = useForm({
    revision: 0,
    items: [] as { product_ulid: string; quantity: number }[],
    stock_confirmed: false,
    reason: "",
    expected_late_fee: 0 as number | null,
    late_fee_action: null as "pay" | "waive" | null,
    late_fee_waiver_reason: "",
    payment_method: null as string | null,
    payment_confirmed: false,
});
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
            checked.value.includes(i.product_snapshot.ulid),
        ),
);
watch(open, (value) => {
    if (value) {
        form.reset();
        form.clearErrors();
        checked.value = [];
        form.revision = props.rental.revision;
        resetFee();
    }
});
watch(checked, () => {
    form.stock_confirmed = false;
});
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
        !form.stock_confirmed ||
        !feeReady.value
    )
        return;
    form.items = props.rental.items
        .filter((i) => checked.value.includes(i.product_snapshot.ulid))
        .map((i) => ({
            product_ulid: i.product_snapshot.ulid,
            quantity: i.quantity,
        }));
    form.post(store({ rental: props.rental.ulid }).url, {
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
        <DialogContent class="max-h-[90dvh] overflow-y-auto">
            <DialogHeader
                ><DialogTitle>Pengembalian barang</DialogTitle
                ><DialogDescription
                    >Periksa seluruh jumlah barang secara fisik. Pengembalian
                    sebagian belum tersedia. Waktu aktual dicatat oleh
                    server.</DialogDescription
                ></DialogHeader
            >
            <form class="space-y-4" @submit.prevent="submit">
                <p class="text-sm font-medium">
                    Checklist barang <span class="text-destructive">*</span>
                </p>
                <div
                    class="max-h-60 space-y-2 overflow-y-auto rounded-md border p-2"
                >
                    <label
                        v-for="item in rental.items"
                        :key="item.product_snapshot.ulid"
                        class="flex cursor-pointer items-center gap-3 rounded-md border p-3 text-sm"
                    >
                        <input
                            v-model="checked"
                            type="checkbox"
                            :value="item.product_snapshot.ulid"
                            :disabled="form.processing"
                        />
                        <span class="flex-1 break-words">{{
                            item.product_snapshot.name
                        }}</span
                        ><strong>{{ item.quantity }} unit</strong>
                    </label>
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ checked.length }} / {{ rental.items.length }} jenis
                    barang diperiksa.
                </p>
                <div class="space-y-2">
                    <Label for="return-note">Catatan pengembalian</Label
                    ><textarea
                        id="return-note"
                        v-model="form.reason"
                        maxlength="500"
                        rows="2"
                        :disabled="form.processing"
                        class="w-full rounded-md border bg-background p-2 text-sm"
                    />
                </div>
                <label class="flex cursor-pointer items-start gap-2 text-sm"
                    ><input
                        v-model="form.stock_confirmed"
                        type="checkbox"
                        required
                        :disabled="form.processing || !allChecked"
                    /><span
                        >Seluruh barang dan jumlah sudah kembali secara fisik.
                        <span class="text-destructive">*</span></span
                    ></label
                >
                <section class="space-y-3 rounded-md border p-3 text-sm">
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
                <ul
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="space-y-1 text-sm text-destructive"
                >
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <DialogFooter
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
                            !form.stock_confirmed ||
                            !feeReady
                        "
                        >Konfirmasi pengembalian</Button
                    ></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
