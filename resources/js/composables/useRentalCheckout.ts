import { computed, onMounted, onScopeDispose, ref, shallowRef, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { errorText, posApi, PosApiError } from '@/lib/posApi';
import { durationDays, requestId, effectiveLineRate, validUnitPrice, affiliationPayload, type Affiliation, paymentQuote, cashQuote, parseCartItemDraft, MAX_CART_LINES, MAX_CART_QUANTITY, MAX_ITEM_NOTES, type CartItemDraft, type PaymentMode, type CartLine, type Customer, type RentalPolicy, type PaymentMethod, type Product, type RentalPayload, type RentalResult } from '@/lib/rentalPos';
import { index as paymentIndex } from '@/routes/pos/payment-methods';
import { show as policyShow } from '@/routes/pos/late-fee-policy';
import { index as productsIndex } from '@/routes/pos/products';
import { store } from '@/routes/pos/rentals';

export function useRentalCheckout(today: string) {
    const cart = ref<CartLine[]>([]);
    const customer = ref<Customer | null>(null);
    const affiliation = ref<Affiliation>({}), pickupName = ref(''), transactionRate = ref<number | null>(null);
    const pickup = ref(today), due = ref(today);
    const discountMode = ref<'normal' | 'discount' | 'free'>('normal');
    const discountInput = ref<number | string>('');
    const paymentMode = ref<PaymentMode>('full'), dpInput = ref<number | string>(''), cashTendered = ref<number | string>('');
    const reason = ref(''), payment = ref(''), notes = ref('');
    const methods = ref<PaymentMethod[]>([]), policy = ref<RentalPolicy | null>(null);
    const configLoading = ref(false), configError = ref('');
    const processing = ref(false), pending = shallowRef<RentalPayload | null>(null), uncertain = ref(false);
    const result = ref<RentalResult | null>(null), errors = ref<Record<string, string[]>>({}), message = ref('');
    const locked = computed(() => processing.value || !!pending.value || !!result.value);
    const duration = computed(() => durationDays(pickup.value, due.value));
    const validDates = computed(() => Number.isFinite(duration.value) && duration.value >= 0 && duration.value <= 366);
    const days = computed(() => validDates.value ? Math.max(1, duration.value) : 1);
    const rate = computed(() => transactionRate.value ?? policy.value?.daily_rate ?? null);
    const pricesReady = computed(() => cart.value.every(l => validUnitPrice(effectiveLineRate(l, rate.value))));
    const subtotal = computed(() => cart.value.reduce((sum, line) => sum + (effectiveLineRate(line, rate.value) ?? 0) * line.quantity, 0));
    const discount = computed(() => discountMode.value === 'free' ? subtotal.value : discountMode.value === 'discount' ? Number(discountInput.value) : 0);
    const validDiscount = computed(() => Number.isSafeInteger(discount.value) && discount.value >= 0 && discount.value <= subtotal.value && (discountMode.value !== 'discount' || discount.value > 0));
    const total = computed(() => validDiscount.value ? subtotal.value - discount.value : 0);
    const quote = computed(() => paymentQuote(total.value, paymentMode.value, Number(dpInput.value)));
    const cashRequired = computed(() => quote.value.valid && quote.value.paid > 0 && payment.value === 'cash');
    const cash = computed(() => cashQuote(quote.value.paid, cashTendered.value));
    watch([payment, () => quote.value.mode, () => quote.value.paid], () => { cashTendered.value = ''; });
    const canSubmit = computed(() => !locked.value && !configLoading.value && !configError.value && !!policy.value && pricesReady.value && !!customer.value && !!pickupName.value.trim() && cart.value.length > 0 && cart.value.length <= MAX_CART_LINES && cart.value.every(line => !line.unavailable && Number.isInteger(line.quantity) && line.quantity >= 1 && line.quantity <= MAX_CART_QUANTITY && line.notes.length <= MAX_ITEM_NOTES) && validDates.value && Number.isSafeInteger(subtotal.value) && subtotal.value <= 1e12 && validDiscount.value && (discountMode.value === 'normal' || !!reason.value.trim()) && (quote.value.valid && (!cashRequired.value || cash.value.valid) && (quote.value.paid === 0 || methods.value.some(m => m.code === payment.value))));
    let configController: AbortController | undefined;
    async function loadConfig() {
        configController?.abort();
        const controller = new AbortController(); configController = controller;
        configLoading.value = true; configError.value = '';
        try {
            const params = new URLSearchParams();
            for (const id of new Set(cart.value.map(l => l.ulid))) params.append('product_ulids[]', id);
            const [nextMethods, nextPolicy, quoted] = await Promise.all([
                posApi<PaymentMethod[]>(paymentIndex().url, undefined, controller.signal),
                posApi<RentalPolicy>(policyShow().url, undefined, controller.signal),
                params.size ? posApi<Product[]>(productsIndex().url + '?' + params.toString(), undefined, controller.signal) : Promise.resolve([]),
            ]);
            if (configController !== controller) return;
            methods.value = nextMethods; policy.value = nextPolicy;
            const byId = new Map(quoted.map(p => [p.ulid, p]));
            cart.value = cart.value.map(line => ({ ...line, ...byId.get(line.ulid), unavailable: !byId.has(line.ulid) }));
            if (!methods.value.some(m => m.code === payment.value)) payment.value = '';
        } catch (err) {
            if (configController === controller) { configError.value = errorText(err); policy.value = null; }
        } finally { if (configController === controller) configLoading.value = false; }
    }
    function add(product: Product, draft: CartItemDraft): boolean {
        if (locked.value || configLoading.value) return false;
        const valid = parseCartItemDraft(draft.quantity, draft.notes, draft.unit_price_override ?? null);
        if (!valid) return false;
        if (cart.value.length >= MAX_CART_LINES) { toast.error('Maksimal 100 baris barang.'); return false; }
        const needsRefresh = cart.value.some(l => l.ulid === product.ulid && (l.daily_rate_override !== product.daily_rate_override || l.unavailable));
        cart.value.push({ ...product, key: requestId(), ...valid });
        if (needsRefresh) {
            toast.info('Tarif barang perlu diperbarui. Periksa kembali keranjang.');
            void loadConfig();
        }
        return true;
    }
    function edit(key: string, draft: CartItemDraft): boolean {
        if (locked.value || configLoading.value) return false;
        const valid = parseCartItemDraft(draft.quantity, draft.notes, draft.unit_price_override ?? null);
        const line = cart.value.find(l => l.key === key);
        if (!valid || !line || line.unavailable) return false;
        Object.assign(line, valid);
        return true;
    }
    function remove(key: string) { if (!locked.value) cart.value = cart.value.filter(l => l.key !== key); }
    async function submit() {
        if (processing.value || result.value) return;
        if (!pending.value) {
            if (!canSubmit.value || !customer.value || !policy.value) return;
            pending.value = {
                request_id: requestId(), customer_ulid: customer.value.ulid, pricing_mode: 'unit', transaction_rate: transactionRate.value, picked_up_by_name: pickupName.value.trim(), ...affiliationPayload(affiliation.value), pickup_date: pickup.value, due_date: due.value,
                items: cart.value.map(l => ({ product_ulid: l.ulid, quantity: l.quantity, notes: l.notes.trim() || null, unit_price_override: l.unit_price_override ?? null, expected_unit_price: effectiveLineRate(l, rate.value)! })),
                discount: discount.value, discount_reason: discountMode.value === 'normal' ? null : reason.value.trim(),
                cash_tendered: cashRequired.value ? Number(cashTendered.value) : null, payment_mode: quote.value.mode, dp_amount: quote.value.mode === 'dp' ? quote.value.paid : 0,
                payment_method: quote.value.paid === 0 ? null : payment.value, notes: notes.value.trim() || null,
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
                if (err.errors.expected_subtotal || err.errors.expected_policy_revision || err.errors.daily_rate || err.errors.items || Object.keys(err.errors).some(k => k.startsWith('items.'))) { message.value += ' Periksa tarif terbaru sebelum menyimpan kembali.'; void loadConfig(); }
            } else {
                uncertain.value = true;
                message.value = 'Status penyimpanan belum pasti. Jangan buat transaksi baru. Coba ulang permintaan yang sama untuk menghindari transaksi ganda. ' + errorText(err);
            }
            toast.error(message.value);
        } finally { processing.value = false; }
    }
    function reset() {
        if (!result.value || processing.value || pending.value) return;
        cart.value = []; customer.value = null; affiliation.value = {}; pickupName.value = ''; transactionRate.value = null; pickup.value = today; due.value = today;
        paymentMode.value = 'full'; dpInput.value = ''; cashTendered.value = ''; discountMode.value = 'normal'; discountInput.value = ''; reason.value = ''; payment.value = ''; notes.value = '';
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
    return { cart, customer, affiliation, pickupName, transactionRate, pricesReady, pickup, due, discountMode, discountInput, reason, payment, paymentMode, dpInput, quote, cashTendered, cashRequired, notes, methods, policy, configLoading, configError, processing, pending, uncertain, result, errors, message, locked, duration, validDates, days, rate, subtotal, discount, validDiscount, total, canSubmit, loadConfig, add, edit, remove, submit, reset };
}
