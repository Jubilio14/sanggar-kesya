<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cancel } from '@/routes/pos/rentals';
import { rupiah, type PaymentMethod } from '@/lib/rentalPos';
import type { ManagedRental } from '@/lib/rentalManagement';
const props = defineProps<{ rental: ManagedRental; paymentMethods: PaymentMethod[] }>();
const open = defineModel<boolean>('open', { required: true });
const form = useForm({ revision: 0, reason: '', refund_confirmed: false, stock_confirmed: false, payment_method: '' });
watch(() => form.payment_method, () => { form.refund_confirmed = false; });
watch(open, value => { if (value) { form.reset(); form.clearErrors(); form.revision = props.rental.revision; } });
function submit() { if (form.processing) return; form.post(cancel({ rental: props.rental.ulid }).url, { preserveScroll: true, onSuccess: () => { open.value = false; }, onError: () => toast.error('Pembatalan gagal. Periksa pesan validasi.') }); }
</script>
<template>
    <Dialog :open="open" @update:open="v => { if (!form.processing) open = v }"><DialogContent><DialogHeader><DialogTitle>Batalkan transaksi?</DialogTitle><DialogDescription>Alokasi stok akan dilepas. Transaksi dan seluruh riwayat tetap disimpan. Pastikan seluruh barang masih tersedia secara fisik / sudah kembali.</DialogDescription></DialogHeader>
        <form class="space-y-4" @submit.prevent="submit"><div class="space-y-2"><Label for="cancel-reason" required>Alasan pembatalan</Label><textarea id="cancel-reason" v-model="form.reason" required maxlength="500" :disabled="form.processing" rows="3" class="w-full rounded-md border bg-background p-2 text-sm" /></div>
        <label class="flex items-start gap-2 text-sm"><input v-model="form.stock_confirmed" type="checkbox" required :disabled="form.processing" /><span>Saya memastikan semua barang tersedia secara fisik / sudah kembali. <span class="text-destructive">*</span></span></label>
        <div v-if="rental.total_amount>0" class="space-y-2"><Label for="refund-method" required>Metode refund</Label><select id="refund-method" v-model="form.payment_method" required :disabled="form.processing" class="w-full rounded-md border bg-background p-2 text-sm"><option value="" disabled>Pilih metode</option><option v-for="m in paymentMethods" :key="m.code" :value="m.code">{{ m.name }}</option></select></div>
        <label v-if="rental.total_amount>0" class="flex items-start gap-2 text-sm"><input v-model="form.refund_confirmed" type="checkbox" required :disabled="form.processing" class="mt-1" /><span>Saya mengonfirmasi dana {{ rupiah(rental.total_amount) }} sudah dikembalikan secara manual. Sistem tidak melakukan transfer otomatis. <span class="text-destructive">*</span></span></label>
        <ul v-if="Object.keys(form.errors).length" role="alert" class="space-y-1 text-sm text-destructive"><li v-for="(error,key) in form.errors" :key="key">{{ error }}</li></ul><DialogFooter><Button type="button" variant="outline" :disabled="form.processing" @click="open=false">Kembali</Button><Button type="submit" variant="destructive" :disabled="form.processing || !form.stock_confirmed || !form.reason.trim() || (rental.total_amount>0 && (!form.refund_confirmed || !form.payment_method))">Batalkan transaksi</Button></DialogFooter></form>
    </DialogContent></Dialog>
</template>
