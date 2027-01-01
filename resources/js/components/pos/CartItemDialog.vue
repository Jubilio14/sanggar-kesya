<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Minus, Plus, ShoppingBag, Check } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import ProductThumbnail from '@/components/pos/ProductThumbnail.vue';
import { cartItemSubtotal, effectiveDailyRate, MAX_CART_QUANTITY, MAX_ITEM_NOTES, parseCartItemDraft, rupiah, type CartItemDraft, type CartLine, type Product } from '@/lib/rentalPos';

const props = defineProps<{
    item: Product | CartLine | null;
    days: number;
    rate: number | null;
    validDates: boolean;
    disabled: boolean;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: [draft: CartItemDraft]; restoreFocus: [] }>();
const quantity = ref<number | string>(1);
const notes = ref('');
const override = ref<number | string>('');
const editing = computed(() => !!props.item && 'key' in props.item);
const unavailable = computed(() => !!props.item && 'unavailable' in props.item && props.item.unavailable);
const dailyRate = computed(() => props.item ? effectiveDailyRate(props.item, props.rate) : null);
const draft = computed(() => parseCartItemDraft(quantity.value, notes.value, override.value));
const subtotal = computed(() => draft.value && props.validDates && !unavailable.value
    ? cartItemSubtotal(draft.value.quantity, draft.value.unit_price_override ?? dailyRate.value)
    : null);
const canConfirm = computed(() => !!props.item && !!draft.value && subtotal.value !== null && !props.disabled && !unavailable.value);

watch(open, value => {
    if (!value) return;
    const item = props.item;
    quantity.value = item && 'key' in item ? item.quantity : 1;
    notes.value = item && 'key' in item ? item.notes : '';
    override.value = item && 'key' in item ? item.unit_price_override ?? '' : '';
});

function step(delta: number) {
    const value = parseCartItemDraft(quantity.value, '')?.quantity;
    quantity.value = value === undefined ? 1 : Math.max(1, Math.min(MAX_CART_QUANTITY, value + delta));
}
function confirm() {
    if (canConfirm.value && draft.value) emit('confirm', draft.value);
}
function initialFocus(event: Event) {
    // Avoid opening the mobile keyboard before the cashier asks to type.
    event.preventDefault();
    document.querySelector<HTMLElement>('[data-cart-item-title]')?.focus({ preventScroll: true });
}
function restoreFocus(event: Event) {
    event.preventDefault();
    emit('restoreFocus');
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="flex max-h-[92dvh] flex-col overflow-hidden gap-3 sm:max-w-md max-sm:inset-x-0 max-sm:top-auto max-sm:bottom-0 max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-b-none max-sm:rounded-t-2xl max-sm:pb-[max(1.25rem,env(safe-area-inset-bottom))] max-sm:data-[state=open]:zoom-in-100 max-sm:data-[state=closed]:zoom-out-100 max-sm:data-[state=open]:slide-in-from-bottom-full max-sm:data-[state=closed]:slide-out-to-bottom-full"
            @open-auto-focus="initialFocus" @close-auto-focus="restoreFocus">
            <div aria-hidden="true" class="mx-auto -mt-2 h-1 w-9 shrink-0 rounded-full bg-border sm:hidden" />
            <DialogHeader class="shrink-0 pr-7 text-left">
                <DialogTitle data-cart-item-title tabindex="-1" class="text-lg outline-none">{{ editing ? 'Edit barang' : 'Tambah barang' }}</DialogTitle>
                <DialogDescription class="sr-only">Atur jumlah dan catatan barang yang disewa.</DialogDescription>
            </DialogHeader>
            <form class="flex min-h-0 flex-col gap-4" @submit.prevent="confirm">
                <ScrollRegion label="Informasi barang" viewport-class="min-h-0">
                    <div v-if="item" class="space-y-5 p-0.5">
                        <div class="flex items-center gap-3 rounded-xl border bg-muted/40 p-3">
                            <ProductThumbnail :src="item.image_url" class="size-16" />
                            <div class="min-w-0 flex-1">
                                <p class="break-words font-semibold">{{ item.name }}</p>
                                <p class="mt-1 text-sm text-muted-foreground">{{ dailyRate === null ? 'Tarif belum diatur' : rupiah(dailyRate) + ' / barang' }}</p>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <Label required for="cart-item-quantity">Jumlah barang</Label>
                            <div class="flex h-14 items-stretch overflow-hidden rounded-lg border bg-card focus-within:border-ring">
                                <Button type="button" variant="ghost" class="h-full w-14 shrink-0 rounded-r-none border-r p-0" aria-label="Kurangi jumlah" :disabled="disabled || Number(quantity) <= 1" @click="step(-1)"><Minus class="size-5" /></Button>
                                <input id="cart-item-quantity" v-model.number="quantity" type="number" inputmode="numeric" min="1" :max="MAX_CART_QUANTITY" step="1" required :disabled="disabled" :aria-invalid="!parseCartItemDraft(quantity, '')" class="min-w-0 flex-1 bg-transparent px-2 text-center text-xl font-semibold tabular-nums outline-none [appearance:textfield] focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none" />
                                <Button type="button" variant="ghost" class="h-full w-14 shrink-0 rounded-l-none border-l p-0" aria-label="Tambah jumlah" :disabled="disabled || Number(quantity) >= MAX_CART_QUANTITY" @click="step(1)"><Plus class="size-5" /></Button>
                            </div>
                            <p v-if="!parseCartItemDraft(quantity, '')" class="text-xs text-destructive" role="alert">Jumlah harus berupa bilangan bulat dari 1 sampai 1.000.000.</p>
                        </div>
                        <div class="space-y-2"><Label for="item-price">Harga per barang (Rp)</Label><Input id="item-price" type="number" min="1" max="1000000000" step="1" v-model="override" :placeholder="dailyRate === null ? 'Masukkan harga' : String(dailyRate)" :disabled="disabled" /><p class="text-xs text-muted-foreground">Kosongkan untuk menggunakan harga barang/default. Perubahan hanya untuk transaksi ini.</p><p v-if="!draft && override !== ''" class="text-xs text-destructive">Periksa harga dan jumlah.</p></div>
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <Label for="cart-item-notes">Catatan <span class="font-normal text-muted-foreground">(opsional)</span></Label>
                                <span class="text-xs tabular-nums text-muted-foreground">{{ notes.length }}/{{ MAX_ITEM_NOTES }}</span>
                            </div>
                            <textarea id="cart-item-notes" v-model="notes" :maxlength="MAX_ITEM_NOTES" :disabled="disabled" rows="3" placeholder="Contoh: warna maroon, ukuran L" class="w-full resize-y rounded-lg border bg-card px-3 py-2.5 text-base focus-visible:ring-2 focus-visible:ring-ring sm:text-sm" />
                            <p v-if="unavailable" role="alert" class="text-sm text-destructive">Barang tidak tersedia. Hapus dari keranjang.</p>
                        </div>
                    </div>
                </ScrollRegion>
                <div class="shrink-0 space-y-3 border-t pt-3">
                    <div class="flex items-center justify-between gap-3 rounded-lg bg-accent px-3 py-3 text-accent-foreground">
                        <div class="min-w-0">
                            <p class="text-sm font-medium">Subtotal barang</p>
                            <p class="text-xs">{{ draft ? draft.quantity : '—' }} barang × harga satuan</p>
                        </div>
                        <strong class="min-w-0 break-words text-right text-lg tabular-nums" aria-live="polite">{{ subtotal === null ? '—' : rupiah(subtotal) }}</strong>
                    </div>
                    <div class="flex gap-2">
                        <Button type="button" variant="outline" class="h-12 shrink-0 px-5" @click="open = false">Batal</Button>
                        <Button type="submit" class="h-12 min-w-0 flex-1 px-3" :disabled="!canConfirm">
                            <Check v-if="editing" class="size-4" /><ShoppingBag v-else class="size-4" /> {{ editing ? 'Simpan perubahan' : 'Tambah ke keranjang' }}
                        </Button>
                    </div>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
