<script setup lang="ts">
import { computed, watch } from 'vue';
import CashTender from '@/components/pos/CashTender.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import FilterSelect from '@/components/shared/FilterSelect.vue';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { show } from '@/routes/pos/rentals';
import { cashQuote, rupiah, type PaymentMethod } from '@/lib/rentalPos';
import type { ManagedRental } from '@/lib/rentalManagement';

import { rentalActionUrl } from '@/lib/rentalManagement';
const props = defineProps<{ rental: ManagedRental; paymentMethods: PaymentMethod[] }>();
const page = usePage();
const open = defineModel<boolean>('open', { required: true });
const form = useForm({ revision: 0, expected_balance: 0, settlement_method: '', settlement_confirmed: false, settlement_cash_tendered: '' as number | string });
watch(open, value => { if (value) { form.reset(); form.clearErrors(); form.revision = props.rental.revision; form.expected_balance = props.rental.balance_due; } });
const cashReady = computed(() => form.settlement_method !== 'cash' || cashQuote(form.expected_balance, form.settlement_cash_tendered).valid);
watch(() => form.settlement_method, () => { form.settlement_confirmed = false; form.settlement_cash_tendered = ''; });
watch(() => form.settlement_cash_tendered, () => { form.settlement_confirmed = false; });
function submit() {
    if (form.processing || !form.settlement_confirmed || !cashReady.value || !form.settlement_method || form.expected_balance !== props.rental.balance_due || form.revision !== props.rental.revision) return;
    form.transform(data => ({ ...data, settlement_cash_tendered: data.settlement_method === 'cash' ? Number(data.settlement_cash_tendered) : null })).post(rentalActionUrl(show({ rental: props.rental.ulid }).url + '/settle', page.url), { preserveScroll: true, onSuccess: () => { open.value = false; }, onError: () => toast.error('Pelunasan gagal. Periksa pesan validasi.') });
}
</script>
<template>
    <Dialog :open="open" @update:open="v => { if (!form.processing) open = v }">
        <DialogContent class="flex max-h-[90dvh] flex-col overflow-hidden">
            <DialogHeader><DialogTitle>Pelunasan pembayaran</DialogTitle><DialogDescription>{{ rental.receipt_number }} · {{ rental.customer_snapshot.name }}</DialogDescription></DialogHeader>
            <form class="flex min-h-0 flex-col gap-4" @submit.prevent="submit">
                <ScrollRegion label="Pelunasan" viewport-class="min-h-0"><div class="space-y-4 p-0.5">
                    <div class="space-y-2 rounded-xl bg-muted p-4 text-sm">
                        <div class="flex justify-between gap-2"><span>Total sewa</span><span>{{ rupiah(rental.total_amount) }}</span></div>
                        <div class="flex justify-between gap-2"><span>Sudah dibayar</span><span>{{ rupiah(rental.paid_amount) }}</span></div>
                        <div class="flex justify-between gap-2 border-t pt-3 font-semibold"><span>Wajib dibayar</span><span class="text-lg text-primary">{{ rupiah(form.expected_balance) }}</span></div>
                    </div>
                    <div class="space-y-1.5"><Label for="settle-method" required>Metode pembayaran</Label><FilterSelect id="settle-method" v-model="form.settlement_method" label="Pilih metode pelunasan" :options="paymentMethods.map(m => ({ value: m.code, label: m.name }))" :disabled="form.processing" /></div>
                    <CashTender v-if="form.settlement_method === 'cash'" id="settlement-cash" v-model="form.settlement_cash_tendered" :amount="form.expected_balance" :disabled="form.processing" />
                    <p v-if="!paymentMethods.length" class="text-sm text-destructive">Belum ada metode pembayaran aktif.</p>
                    <label class="flex cursor-pointer items-start gap-2 text-sm"><input v-model="form.settlement_confirmed" type="checkbox" :disabled="form.processing" required class="mt-1 accent-primary" /><span>Saya telah menerima pembayaran sebesar {{ rupiah(form.expected_balance) }}. <span class="text-destructive">*</span></span></label>
                    <p v-if="form.revision !== rental.revision" class="text-sm text-destructive">Transaksi berubah. Tutup dialog dan periksa detail terbaru.</p>
                    <ul v-if="Object.keys(form.errors).length" role="alert" class="text-sm text-destructive"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul>
                </div></ScrollRegion>
                <DialogFooter class="shrink-0"><Button type="button" variant="outline" :disabled="form.processing" @click="open=false">Batal</Button><Button type="submit" :disabled="form.processing || !form.settlement_confirmed || !cashReady || !form.settlement_method || form.revision !== rental.revision || form.expected_balance !== rental.balance_due">{{ form.processing ? 'Menyimpan…' : 'Konfirmasi pelunasan' }}</Button></DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
