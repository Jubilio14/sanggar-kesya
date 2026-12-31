<script setup lang="ts">
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cancel } from '@/routes/pos/rentals';
import { rupiah } from '@/lib/rentalPos';
import type { ManagedRental } from '@/lib/rentalManagement';
import { rentalActionUrl } from '@/lib/rentalManagement';
const props = defineProps<{ rental: ManagedRental }>();
const page = usePage();
const open = defineModel<boolean>('open', { required: true });
const form = useForm({ revision: 0, reason: '', no_refund_confirmed: false, stock_confirmed: false });
watch(open, value => { if (value) { form.reset(); form.clearErrors(); form.revision = props.rental.revision; } });
function submit() { if (form.processing) return; form.post(rentalActionUrl(cancel({ rental: props.rental.ulid }).url, page.url), { preserveScroll: true, onSuccess: () => { open.value = false; }, onError: () => toast.error('Pembatalan gagal. Periksa pesan validasi.') }); }
</script>
<template>
    <Dialog :open="open" @update:open="v => { if (!form.processing) open = v }"><DialogContent class="flex flex-col overflow-hidden"><DialogHeader class="shrink-0"><DialogTitle>Batalkan transaksi?</DialogTitle><DialogDescription>Transaksi dan seluruh riwayat tetap disimpan. Pastikan seluruh barang masih tersedia secara fisik / sudah kembali.</DialogDescription></DialogHeader>
        <form class="flex min-h-0 flex-col gap-3" @submit.prevent="submit"><ScrollRegion label="Isi form kasir" viewport-class="min-h-0"><div class="space-y-4 p-0.5"><div class="space-y-2"><Label for="cancel-reason">Catatan pembatalan (opsional)</Label><textarea id="cancel-reason" v-model="form.reason" maxlength="500" :disabled="form.processing" rows="3" class="w-full rounded-md border bg-background p-2 text-sm" /></div>
        <label class="flex items-start gap-2 text-sm"><input v-model="form.stock_confirmed" type="checkbox" required :disabled="form.processing" /><span>Saya memastikan semua barang tersedia secara fisik / sudah kembali. <span class="text-destructive">*</span></span></label>
        <div v-if="rental.paid_amount > 0" class="rounded-md border bg-muted/50 p-3 text-sm"><p class="font-medium">Pembayaran tidak dikembalikan</p><p class="mt-1 text-muted-foreground">Dana {{ rupiah(rental.paid_amount) }} tetap tercatat sebagai penerimaan.</p></div>
        <p v-if="rental.balance_due > 0" class="text-sm text-muted-foreground">Sisa tagihan {{ rupiah(rental.balance_due) }} tidak ditagih setelah pembatalan.</p>
        <label class="flex items-start gap-2 text-sm"><input v-model="form.no_refund_confirmed" type="checkbox" required :disabled="form.processing" class="mt-1" /><span>Saya memahami pembatalan tidak mengembalikan dana pelanggan. <span class="text-destructive">*</span></span></label>
        <ul v-if="Object.keys(form.errors).length" role="alert" class="space-y-1 text-sm text-destructive"><li v-for="(error,key) in form.errors" :key="key">{{ error }}</li></ul></div></ScrollRegion><DialogFooter class="shrink-0"><Button type="button" variant="outline" :disabled="form.processing" @click="open=false">Kembali</Button><Button type="submit" variant="destructive" :disabled="form.processing || !form.stock_confirmed || !form.no_refund_confirmed">Batalkan transaksi</Button></DialogFooter></form>
    </DialogContent></Dialog>
</template>
