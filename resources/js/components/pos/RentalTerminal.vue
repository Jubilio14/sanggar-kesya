<script setup lang="ts">
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { Head } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, CalendarDays, Check, CreditCard, RefreshCw, ShoppingBag, UserRound, ChevronRight } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import ProductPicker from '@/components/pos/ProductPicker.vue';
import CartItems from '@/components/pos/CartItems.vue';
import CartItemDialog from '@/components/pos/CartItemDialog.vue';
import InstitutionPicker from '@/components/customers/InstitutionPicker.vue';
import CustomerPicker from '@/components/pos/CustomerPicker.vue';
import RentalSuccess from '@/components/pos/RentalSuccess.vue';
import { useRentalCheckout } from '@/composables/useRentalCheckout';
import { rupiah, pickAffiliation, institutionLabel, type Customer, type Product, type CartLine, type CartItemDraft } from '@/lib/rentalPos';

const props = defineProps<{ today: string }>();
import CashTender from '@/components/pos/CashTender.vue';
const { cart, customer, affiliation, pickupName, transactionRate, pricesReady, pickup, due, discountMode, discountInput, reason, payment, paymentMode, dpInput, quote, cashTendered, cashRequired, notes, methods, policy, configLoading, configError, processing, pending, result, errors, message, locked, validDates, days, rate, subtotal, discount, validDiscount, total, canSubmit, loadConfig, add, edit, remove, submit, reset } = useRentalCheckout(props.today);
const rateOpen = ref(false), rateDraft = ref<number | string>('');
const validRate = computed(() => Number.isSafeInteger(Number(rateDraft.value)) && Number(rateDraft.value) >= 1000 && Number(rateDraft.value) <= 1e9 && Number(rateDraft.value) % 1000 === 0);
function editRate() { rateDraft.value = rate.value ?? 1000; rateOpen.value = true; }
const picker = ref<InstanceType<typeof ProductPicker> | null>(null);
const customerOpen = ref(false);
const datesOpen = ref(false);
const paymentOpen = ref(false);
const mobileCart = ref(false);
const itemOpen = ref(false);
const selectedProduct = ref<Product | null>(null);
const selectedLineKey = ref<string | null>(null);
const selectedItem = computed(() => selectedLineKey.value === null ? selectedProduct.value : cart.value.find(l => l.key === selectedLineKey.value) ?? null);
let itemTrigger: HTMLElement | null = null;
function openAddItem(product: Product, trigger: HTMLElement) {
    if (locked.value || configLoading.value) return;
    selectedLineKey.value = null;
    selectedProduct.value = product;
    itemTrigger = trigger;
    itemOpen.value = true;
}
function openEditItem(line: CartLine, trigger: HTMLElement) {
    if (locked.value || configLoading.value || line.unavailable) return;
    selectedProduct.value = null;
    selectedLineKey.value = line.key;
    itemTrigger = trigger;
    itemOpen.value = true;
}
function saveItem(draft: CartItemDraft) {
    const saved = selectedLineKey.value === null
        ? !!selectedProduct.value && add(selectedProduct.value, draft)
        : edit(selectedLineKey.value, draft);
    if (saved) {
        itemOpen.value = false;
        toast.success(selectedLineKey.value === null ? 'Barang ditambahkan ke keranjang.' : 'Barang diperbarui.', { duration: 1800 });
    }
}
function restoreItemFocus() {
    const trigger = itemTrigger;
    void nextTick(() => { if (trigger?.isConnected && !itemOpen.value) trigger.focus({ preventScroll: true }); });
}

const units = computed(() => cart.value.reduce((sum, line) => sum + line.quantity, 0));
const unavailable = computed(() => cart.value.some(l => l.unavailable));
const shownTotal = computed(() => unavailable.value || !pricesReady.value || !validDiscount.value || !validDates.value ? '—' : rupiah(total.value));
const checkoutReady = computed(() => !locked.value && !!cart.value.length && !unavailable.value && !configLoading.value && !configError.value && pricesReady.value && !!policy.value);
const dateFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const fmtDate = (value: string) => value && Number.isFinite(Date.parse(value)) ? dateFormat.format(new Date(value + 'T00:00:00Z')) : 'Pilih tanggal';
const dateSummary = computed(() => validDates.value ? (pickup.value === due.value ? fmtDate(pickup.value) : fmtDate(pickup.value) + ' – ' + fmtDate(due.value)) : 'Periksa tanggal sewa');

function chooseCustomer(value: Customer | null) {
    if (locked.value) return;
    customer.value = value;
    pickupName.value = value?.name ?? '';
    affiliation.value = pickAffiliation(value);
}
function startPayment() {
    if (!checkoutReady.value) return;
    if (!customer.value || !pickupName.value.trim()) { customerOpen.value = true; return; }
    if (!validDates.value) { datesOpen.value = true; return; }
    paymentOpen.value = true;
}
function checkout() {
    if (!canSubmit.value) return;
    paymentOpen.value = false;
    mobileCart.value = true;
    void submit();
}
function refreshCatalog() { void loadConfig(); void picker.value?.refresh(); }
function nextRental() {
    reset();
    mobileCart.value = false;
}
watch(configLoading, loading => { if (!loading && (errors.value.expected_subtotal || errors.value.items)) void picker.value?.refresh(); });
watch(result, value => {
    if (value) { customerOpen.value = false; datesOpen.value = false; paymentOpen.value = false; itemOpen.value = false; }
});
</script>

<template>
    <Head title="Kasir" />
    <div v-if="result" class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-8">
        <RentalSuccess :result="result" @next="nextRental" />
    </div>
    <div v-else class="pos-terminal">
        <section :class="['pos-catalog', { 'pos-mobile-hidden': mobileCart }]">
            <div class="pos-catalog-heading">
                <div class="min-w-0">
                    <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Sewa baru</h1>
                    <p class="mt-1 text-sm text-muted-foreground">Pilih jenis barang</p>
                </div>
                <button v-if="policy && !configError" type="button" :disabled="locked || configLoading" class="shrink-0 rounded-lg bg-accent px-3 py-2 text-right text-accent-foreground hover:ring-2 hover:ring-primary" @click="editRate">
                    <p class="text-sm font-semibold tabular-nums sm:text-base">{{ rate === null ? 'Atur harga' : rupiah(rate) }}</p>
                    <p class="text-[11px]">{{ transactionRate === null ? 'Ubah tarif default' : 'Tarif transaksi ini' }} / barang</p>
                </button>
            </div>
            <div v-if="configLoading || configError" class="pos-config-notice">
                <span v-if="configLoading" role="status">Memuat tarif penyewaan…</span>
                <span v-else role="alert">{{ configError || 'Tarif belum diatur.' }}</span>
                <Button v-if="!configLoading" type="button" variant="outline" size="sm" :disabled="locked" @click="loadConfig"><RefreshCw class="size-4" /> Muat ulang</Button>
            </div>
            <ProductPicker ref="picker" terminal :default-rate="rate" :disabled="locked || configLoading" @add="openAddItem" />
            <div class="pos-mobile-catalog-footer">
                <div class="min-w-0" aria-live="polite"><p class="text-xs text-muted-foreground">{{ units }} unit · Total</p><p class="break-all text-lg font-semibold tabular-nums">{{ shownTotal }}</p></div>
                <Button type="button" class="h-12 shrink-0 gap-2 px-4" @click="mobileCart = true"><ShoppingBag class="size-5" /> Keranjang <span class="rounded-full bg-primary-foreground/20 px-2 text-xs">{{ units }}</span></Button>
            </div>
        </section>
        <section :class="['pos-order', { 'pos-mobile-hidden': !mobileCart }]" aria-label="Keranjang penyewaan">
            <div class="pos-order-header">
                <div class="flex items-center gap-2">
                    <button type="button" class="pos-mobile-back size-10 place-items-center rounded-md border" aria-label="Kembali ke katalog" @click="mobileCart = false"><ArrowLeft class="size-5" /></button>
                    <h2 class="text-lg font-semibold">Keranjang</h2>
                </div>
                <span aria-live="polite" class="rounded-md bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">{{ units }} unit</span>
            </div>
            <div class="pos-order-context">
                <button type="button" class="pos-context-button" :disabled="locked" @click="customerOpen = true">
                    <span class="pos-context-icon"><UserRound class="size-5" /></span>
                    <span class="min-w-0 flex-1 text-left">
                        <span class="block text-xs text-muted-foreground">Pelanggan <span class="text-destructive">*</span></span>
                        <span class="block truncate text-sm font-semibold">{{ customer?.name || 'Pilih pelanggan' }}</span>
                        <span v-if="customer" class="block truncate text-xs text-muted-foreground">{{ customer.phone }}</span><span v-if="institutionLabel(affiliation)" class="block text-xs text-muted-foreground">{{ institutionLabel(affiliation) }}</span><span v-if="pickupName" class="block text-xs text-muted-foreground">Pengambil: {{ pickupName }}</span>
                    </span>
                    <ChevronRight class="size-4 shrink-0 text-muted-foreground" />
                </button>
                <button type="button" class="pos-context-button" :disabled="locked" @click="datesOpen = true">
                    <span class="pos-context-icon"><CalendarDays class="size-5" /></span>
                    <span class="min-w-0 flex-1 text-left">
                        <span class="block text-xs text-muted-foreground">Tanggal sewa <span class="text-destructive">*</span></span>
                        <span :class="['block break-words text-sm font-semibold', { 'text-destructive': !validDates }]">{{ dateSummary }}</span>
                        <span v-if="validDates" class="block text-xs text-muted-foreground">{{ days }} hari</span>
                    </span>
                    <ChevronRight class="size-4 shrink-0 text-muted-foreground" />
                </button>
            </div>
            <ScrollRegion label="Barang di keranjang" class="flex-1" viewport-class="flex-1 min-h-0">
                <div v-if="message || Object.keys(errors).length" role="alert" class="m-3 space-y-2 rounded-lg border border-destructive/50 bg-card p-3 text-sm text-destructive">
                    <p>{{ message }}</p>
                    <ul class="list-disc space-y-1 pl-5"><li v-for="(messages, key) in errors" :key="key">{{ messages.join(' ') }}</li></ul>
                    <Button v-if="!pending && (errors.expected_subtotal || errors.items || Object.keys(errors).some(k => k.startsWith('items.')))" type="button" variant="outline" size="sm" @click="refreshCatalog">Muat ulang katalog</Button>
                </div>
                <CartItems :cart="cart" :days="days" :rate="rate" :valid-dates="validDates" :disabled="locked || configLoading" @edit="openEditItem" @remove="remove" />
            </ScrollRegion>
            <div class="pos-order-footer">
                <div class="space-y-1.5 text-sm">
                    <div class="flex justify-between gap-2 text-muted-foreground"><span>Subtotal</span><span class="tabular-nums">{{ unavailable || !pricesReady || !validDates ? '—' : rupiah(subtotal) }}</span></div>
                    <div v-if="discountMode !== 'normal'" class="flex justify-between gap-2 text-muted-foreground"><span>Diskon</span><span>{{ validDiscount ? rupiah(discount) : '—' }}</span></div>
                    <div class="flex items-baseline justify-between gap-2 pt-1">
                        <span class="font-semibold">Total</span><strong class="break-all text-right text-2xl font-semibold tracking-tight tabular-nums">{{ shownTotal }}</strong>
                    </div>
                </div>
                <Button v-if="pending" type="button" class="h-14 w-full gap-2 text-base" :disabled="processing" @click="submit">
                    <RefreshCw class="size-5" /> {{ processing ? 'Memeriksa…' : 'Coba ulang transaksi yang sama' }}
                </Button>
                <Button v-else type="button" class="h-14 w-full justify-between px-4 text-base" :disabled="!checkoutReady" @click="startPayment">
                    <span class="flex items-center gap-2"><CreditCard class="size-5" /> {{ processing ? 'Menyimpan…' : 'Lanjut bayar' }}</span><ArrowRight class="size-5" />
                </Button>
                <p v-if="!locked && (!pricesReady || configError) && !configLoading" class="text-center text-xs text-destructive">Atur harga default transaksi atau harga setiap barang.</p>
                <p v-else-if="unavailable" class="text-center text-xs text-destructive">Hapus barang nonaktif sebelum melanjutkan.</p>
                <p v-else-if="!customer && cart.length && checkoutReady" class="text-center text-xs text-muted-foreground">Pilih pelanggan sebelum pembayaran.</p>
            </div>
        </section>

        <CartItemDialog v-model:open="itemOpen" :item="selectedItem" :days="days" :rate="rate" :valid-dates="validDates" :disabled="locked || configLoading" @confirm="saveItem" @restore-focus="restoreItemFocus" />

        <Dialog v-model:open="rateOpen"><DialogContent><DialogHeader><DialogTitle>Atur harga default transaksi</DialogTitle><DialogDescription>Hanya berlaku untuk sewa ini. Harga khusus barang tetap dipakai kecuali diubah di keranjang.</DialogDescription></DialogHeader><div class="space-y-2"><Label for="transaction-rate" required>Harga per barang (Rp)</Label><Input id="transaction-rate" type="number" min="1000" max="1000000000" step="1000" v-model="rateDraft" /></div><DialogFooter><Button variant="outline" @click="transactionRate = null; rateOpen = false">Gunakan harga master</Button><Button :disabled="!validRate || locked" @click="transactionRate = Number(rateDraft); rateOpen = false">Gunakan harga</Button></DialogFooter></DialogContent></Dialog>
        <Dialog v-model:open="customerOpen">
            <DialogContent class="flex flex-col overflow-hidden sm:max-w-lg">
                <DialogHeader class="shrink-0"><DialogTitle>Pilih pelanggan</DialogTitle><DialogDescription>Cari pelanggan terdaftar atau tambahkan pelanggan baru.</DialogDescription></DialogHeader>
<ScrollRegion label="Isi dialog kasir" viewport-class="min-h-0"><div class="space-y-4 p-0.5">
                <CustomerPicker :selected="customer" :disabled="locked" @select="chooseCustomer" />
                <template v-if="customer"><InstitutionPicker v-model="affiliation" :disabled="locked" /><div class="space-y-2"><Label required for="pickup-name">Nama penyewa / pengambil</Label><Input id="pickup-name" v-model="pickupName" maxlength="160" :disabled="locked" placeholder="Nama orang yang mengambil barang" /></div></template>
                </div></ScrollRegion>
<DialogFooter class="shrink-0"><Button type="button" :disabled="!customer || !pickupName.trim()" @click="customerOpen = false">Gunakan pelanggan</Button></DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="datesOpen">
            <DialogContent class="flex flex-col overflow-hidden">
                <DialogHeader class="shrink-0"><DialogTitle>Informasi penyewaan</DialogTitle><DialogDescription>Atur tanggal ambil dan tanggal kembali.</DialogDescription></DialogHeader>
<ScrollRegion label="Isi dialog kasir" viewport-class="min-h-0"><div class="space-y-4 p-0.5">
                <fieldset :disabled="locked" class="space-y-4">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="min-w-0 space-y-2"><Label required for="pickup">Tanggal ambil</Label><Input id="pickup" v-model="pickup" type="date" required /></div>
                        <div class="min-w-0 space-y-2"><Label required for="due">Tanggal kembali</Label><Input id="due" v-model="due" type="date" :min="pickup" required /></div>
                    </div>
                    <p v-if="!validDates" class="text-sm text-destructive">Tanggal kembali tidak boleh mendahului tanggal ambil dan durasi maksimal 366 hari.</p>
                    <p v-else class="rounded-md bg-accent p-3 text-sm text-accent-foreground">Durasi {{ days }} hari · Durasi hanya informasi jadwal, tidak menambah harga.</p>
                    <div class="space-y-2"><Label for="notes">Catatan transaksi</Label><textarea id="notes" v-model="notes" maxlength="1000" rows="3" placeholder="Catatan tambahan…" class="w-full rounded-md border bg-background p-3 text-sm" /></div>
                </fieldset>
                <div v-if="policy?.late_fee_enabled" class="rounded-md bg-muted p-3 text-sm">
                    <p class="font-medium">Kebijakan denda</p>
                    <p v-if="policy.late_fee_enabled" class="mt-1 text-muted-foreground">{{ rupiah(policy.late_fee_rate) }} / {{ policy.late_fee_mode === 'item' ? 'unit barang' : 'transaksi' }} / hari terlambat.</p>
                </div>
                </div></ScrollRegion>
<DialogFooter class="shrink-0"><Button type="button" :disabled="locked || !validDates" @click="datesOpen = false">Selesai</Button></DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="paymentOpen">
            <DialogContent class="flex flex-col overflow-hidden sm:max-w-xl">
                <DialogHeader class="shrink-0"><DialogTitle>Pembayaran</DialogTitle><DialogDescription>{{ customer?.name }} · {{ units }} unit · {{ dateSummary }}</DialogDescription></DialogHeader>
<ScrollRegion label="Isi dialog kasir" viewport-class="min-h-0"><div class="space-y-4 p-0.5">
                <fieldset :disabled="locked" class="space-y-4">
                    <div class="space-y-2">
                        <Label required>Jenis harga</Label>
                        <div class="grid grid-cols-3 gap-2">
                            <button v-for="option in (['normal', 'discount', 'free'] as const)" :key="option" type="button" :aria-pressed="discountMode === option"
                                :class="['pos-option', { 'pos-option--active': discountMode === option }]" @click="discountMode = option">{{ { normal: 'Normal', discount: 'Diskon', free: 'Gratis' }[option] }}</button>
                        </div>
                    </div>
                    <div v-if="discountMode === 'discount'" class="space-y-2"><Label required for="discount">Diskon (Rp)</Label><Input id="discount" v-model="discountInput" type="number" min="1" :max="subtotal" step="1" required /></div>
                    <p v-if="!validDiscount" class="text-sm text-destructive">Diskon harus berupa rupiah bulat, lebih dari nol, dan tidak melebihi subtotal.</p>
                    <div v-if="discountMode !== 'normal'" class="space-y-2"><Label required for="discount-reason">Alasan {{ discountMode === 'free' ? 'gratis' : 'diskon' }}</Label><textarea id="discount-reason" v-model="reason" required maxlength="500" rows="2" class="w-full rounded-md border bg-background p-3 text-sm" /></div>
                    <div v-if="validDiscount && total > 0" class="space-y-2">
                        <Label required>Status pembayaran</Label>
                        <div class="grid grid-cols-3 gap-2">
                            <button v-for="mode in (['full', 'dp', 'unpaid'] as const)" :key="mode" type="button" :aria-pressed="paymentMode === mode" :class="['pos-option', { 'pos-option--active': paymentMode === mode }]" @click="paymentMode = mode">{{ { full: 'Lunas', dp: 'DP', unpaid: 'Belum lunas' }[mode] }}</button>
                        </div>
                        <div v-if="paymentMode === 'dp'" class="space-y-1.5">
                            <Label required for="dp-amount">Nominal DP (Rp)</Label><Input id="dp-amount" v-model="dpInput" type="number" min="1" :max="total - 1" step="1" placeholder="Masukkan uang muka" />
                            <p v-if="!quote.valid" class="text-xs text-destructive">DP harus lebih dari Rp0 dan kurang dari total sewa.</p>
                        </div>
                        <p v-if="paymentMode !== 'full'" class="text-xs text-muted-foreground">Sisa pembayaran wajib dilunasi sekaligus sebelum pengembalian selesai.</p>
                    </div>
                    <div v-if="validDiscount && quote.valid && quote.paid > 0" class="space-y-2">
                        <Label required>Metode pembayaran</Label>
                        <div v-if="methods.length" class="grid grid-cols-2 gap-2">
                            <button v-for="method in methods" :key="method.code" type="button" :aria-pressed="payment === method.code"
                                :class="['pos-option', { 'pos-option--active': payment === method.code }]" @click="payment = method.code">
                                {{ method.name }} <Check v-if="payment === method.code" class="size-4 shrink-0" />
                            </button>
                        </div>
                        <p v-else class="text-sm text-destructive">Belum ada metode pembayaran aktif.</p>
                    </div>
                    <CashTender v-if="cashRequired" id="checkout-cash" v-model="cashTendered" :amount="quote.paid" :disabled="locked" />
                    <p v-if="validDiscount && total === 0" class="text-sm text-muted-foreground">Pembayaran tidak diperlukan jika total Rp0.</p>
                </fieldset>
                <div class="space-y-2 rounded-lg bg-muted p-4 text-sm">
                    <div class="flex justify-between gap-2"><span>Subtotal</span><span>{{ rupiah(subtotal) }}</span></div>
                    <div class="flex justify-between gap-2"><span>Diskon</span><span>{{ validDiscount ? rupiah(discount) : '—' }}</span></div>
                    <div class="flex justify-between gap-2 border-t pt-3 text-xl font-semibold"><span>Total sewa</span><span class="break-all text-right">{{ shownTotal }}</span></div>
                    <template v-if="quote.valid && validDiscount"><div class="flex justify-between gap-2"><span>Dibayar sekarang</span><strong>{{ rupiah(quote.paid) }}</strong></div><div class="flex justify-between gap-2" :class="quote.balance > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-green-700 dark:text-green-400'"><span>Sisa pembayaran</span><strong>{{ rupiah(quote.balance) }}</strong></div></template>
                </div>
                <p v-if="!Number.isSafeInteger(subtotal) || subtotal > 1e12" class="text-sm text-destructive">Subtotal melebihi batas transaksi yang diizinkan. Kurangi jumlah barang atau durasi.</p>
                <p v-else-if="!canSubmit && !locked" class="text-xs text-muted-foreground">Periksa nominal, metode pembayaran, dan alasan potongan harga jika diperlukan.</p>
                <p class="text-xs text-muted-foreground">Pastikan pembayaran sudah diterima (jika berbayar). Transaksi dan nota akan disimpan setelah dikonfirmasi.</p>
                </div></ScrollRegion>
<DialogFooter class="shrink-0">
                    <Button type="button" variant="outline" @click="paymentOpen = false">Kembali</Button>
                    <Button type="button" class="h-12" :disabled="!canSubmit" @click="checkout"><Check class="size-4" /> Konfirmasi &amp; simpan</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
