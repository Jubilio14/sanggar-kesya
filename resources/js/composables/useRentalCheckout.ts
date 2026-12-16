import { computed, onMounted, onScopeDispose, ref, shallowRef } from 'vue';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { errorText, posApi, PosApiError } from '@/lib/posApi';
import { durationDays, requestId, type CartLine, type Customer, type LateFeePolicy, type PaymentMethod, type Product, type RentalPayload, type RentalResult } from '@/lib/rentalPos';
import { index as paymentIndex } from '@/routes/pos/payment-methods';
import { show as policyShow } from '@/routes/pos/late-fee-policy';
import { store } from '@/routes/pos/rentals';

export function useRentalCheckout(today: string) {
    const cart = ref<CartLine[]>([]);
    const customer = ref<Customer | null>(null);
    const pickup = ref(today), due = ref(today);
    const discountMode = ref<'normal' | 'discount' | 'free'>('normal');
    const discountInput = ref<number | string>('');
    const reason = ref(''), payment = ref(''), notes = ref('');
    const methods = ref<PaymentMethod[]>([]), policy = ref<LateFeePolicy | null>(null);
    const configLoading = ref(false), configError = ref('');
    const processing = ref(false), pending = shallowRef<RentalPayload | null>(null), uncertain = ref(false);
    const result = ref<RentalResult | null>(null), errors = ref<Record<string, string[]>>({}), message = ref('');
    const locked = computed(() => processing.value || !!pending.value || !!result.value);
    const duration = computed(() => durationDays(pickup.value, due.value));
    const validDates = computed(() => Number.isFinite(duration.value) && duration.value >= 0 && duration.value <= 366);
    const days = computed(() => validDates.value ? Math.max(1, duration.value) : 1);
    const subtotal = computed(() => cart.value.reduce((sum, line) => sum + line.rental_price * line.quantity * days.value, 0));
    const discount = computed(() => discountMode.value === 'free' ? subtotal.value : discountMode.value === 'discount' ? Number(discountInput.value) : 0);
    const validDiscount = computed(() => Number.isSafeInteger(discount.value) && discount.value >= 0 && discount.value <= subtotal.value && (discountMode.value !== 'discount' || discount.value > 0));
    const total = computed(() => validDiscount.value ? subtotal.value - discount.value : 0);
    const canSubmit = computed(() => !locked.value && !configLoading.value && !configError.value && !!policy.value && !!customer.value && cart.value.length > 0 && cart.value.length <= 100 && cart.value.every(line => line.quantity <= line.available_quantity) && validDates.value && Number.isSafeInteger(subtotal.value) && subtotal.value <= 1e12 && validDiscount.value && (discountMode.value === 'normal' || !!reason.value.trim()) && (total.value === 0 || methods.value.some(m => m.code === payment.value)));
    let configController: AbortController | undefined;
    async function loadConfig() {
        configController?.abort();
        const controller = new AbortController(); configController = controller;
        configLoading.value = true; configError.value = '';
        try {
            const [nextMethods, nextPolicy] = await Promise.all([posApi<PaymentMethod[]>(paymentIndex().url, undefined, controller.signal), posApi<LateFeePolicy>(policyShow().url, undefined, controller.signal)]);
            if (configController !== controller) return;
            methods.value = nextMethods; policy.value = nextPolicy;
            if (!methods.value.some(m => m.code === payment.value)) payment.value = '';
        } catch (err) {
            if (configController === controller) { configError.value = errorText(err); policy.value = null; }
        } finally { if (configController === controller) configLoading.value = false; }
    }
    function add(product: Product) {
        if (locked.value) return;
        const line = cart.value.find(l => l.ulid === product.ulid);
        if (line) {
            Object.assign(line, product);
            if (line.quantity < Math.min(line.available_quantity, 1000000)) line.quantity++;
        } else if (cart.value.length < 100 && product.available_quantity > 0) cart.value.push({ ...product, quantity: 1 });
        else toast.error('Maksimal 100 jenis barang atau stok tidak tersedia.');
    }
    function quantity(ulid: string, value: number) {
        if (locked.value) return;
        const line = cart.value.find(l => l.ulid === ulid);
        if (line && Number.isInteger(value) && value >= 1 && value <= 1000000 && (value <= line.available_quantity || value < line.quantity)) line.quantity = value;
    }
    function remove(ulid: string) { if (!locked.value) cart.value = cart.value.filter(l => l.ulid !== ulid); }
    async function submit() {
        if (processing.value || result.value) return;
        if (!pending.value) {
            if (!canSubmit.value || !customer.value || !policy.value) return;
            pending.value = {
                request_id: requestId(), customer_ulid: customer.value.ulid, pickup_date: pickup.value, due_date: due.value,
                items: cart.value.map(l => ({ product_ulid: l.ulid, quantity: l.quantity })),
                discount: discount.value, discount_reason: discountMode.value === 'normal' ? null : reason.value.trim(),
                payment_method: total.value === 0 ? null : payment.value, notes: notes.value.trim() || null,
                expected_subtotal: subtotal.value, expected_policy_revision: policy.value.revision,
            };
        }
        processing.value = true; errors.value = {}; message.value = '';
        try {
            result.value = await posApi<RentalResult>(store().url, pending.value);
            pending.value = null; uncertain.value = false;
            toast.success('Transaksi penyewaan berhasil disimpan.');
        } catch (err) {
            if (err instanceof PosApiError) errors.value = err.errors;
            if (!uncertain.value && err instanceof PosApiError && [401, 403, 419, 422, 429].includes(err.status)) {
                pending.value = null;
                message.value = errorText(err);
                if (err.errors.expected_subtotal) message.value += ' Hapus barang dengan harga lama dari keranjang, muat ulang katalog, lalu pilih kembali.';
                if (err.errors.expected_policy_revision) void loadConfig();
            } else {
                uncertain.value = true;
                message.value = 'Status penyimpanan belum pasti. Jangan buat transaksi baru. Coba ulang permintaan yang sama untuk menghindari transaksi ganda. ' + errorText(err);
            }
            toast.error(message.value);
        } finally { processing.value = false; }
    }
    function reset() {
        if (!result.value || processing.value || pending.value) return;
        cart.value = []; customer.value = null; pickup.value = today; due.value = today;
        discountMode.value = 'normal'; discountInput.value = ''; reason.value = ''; payment.value = ''; notes.value = '';
        result.value = null; errors.value = {}; message.value = ''; void loadConfig();
    }
    const dirty = computed(() => !!pending.value || (!result.value && (cart.value.length > 0 || !!customer.value)));
    function beforeUnload(event: BeforeUnloadEvent) { if (dirty.value) { event.preventDefault(); event.returnValue = ''; } }
    let removeGuard: (() => void) | undefined;
    onMounted(() => {
        void loadConfig(); window.addEventListener('beforeunload', beforeUnload);
        removeGuard = router.on('before', () => !dirty.value || window.confirm(pending.value ? 'Status transaksi belum pasti. Keluar dapat menghilangkan ID permintaan untuk mencoba ulang. Tetap keluar?' : 'Keranjang belum disimpan. Tinggalkan halaman?'));
    });
    onScopeDispose(() => { configController?.abort(); window.removeEventListener('beforeunload', beforeUnload); removeGuard?.(); });
    return { cart, customer, pickup, due, discountMode, discountInput, reason, payment, notes, methods, policy, configLoading, configError, processing, pending, uncertain, result, errors, message, locked, duration, validDates, days, subtotal, discount, validDiscount, total, canSubmit, loadConfig, add, quantity, remove, submit, reset };
}
