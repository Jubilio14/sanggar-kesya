<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import ProductPicker from '@/components/pos/ProductPicker.vue';
import { update } from '@/routes/pos/rentals';
import { durationDays, rupiah, type Product, type PaymentMethod } from '@/lib/rentalPos';
import type { ManagedRental } from '@/lib/rentalManagement';
const props = defineProps<{ rental: ManagedRental; paymentMethods: PaymentMethod[] }>();
const open = defineModel<boolean>('open', { required: true });
type EditLine = { product_ulid: string; quantity: number; name: string; unit_price: number };
const form = useForm({ revision: 0, pickup_date: '', due_date: '', items: [] as EditLine[], discount: 0, discount_reason: '', notes: '', reason: '', stock_confirmed: false, payment_method: '', payment_confirmed: false, expected_total: 0 });
watch(open, (value) => { if (value) { const r = props.rental; form.clearErrors(); Object.assign(form, { revision: r.revision, pickup_date: r.pickup_date, due_date: r.due_date, items: r.items.map(i => ({ product_ulid: i.product_snapshot.ulid, quantity: i.quantity, name: i.product_snapshot.name, unit_price: i.unit_price })), discount: r.discount, discount_reason: r.discount_reason ?? '', notes: r.notes ?? '', reason: '', stock_confirmed: false, payment_method: '', payment_confirmed: false, expected_total: r.total_amount }); } });
const days = computed(() => durationDays(form.pickup_date, form.due_date));
const subtotal = computed(() => form.items.reduce((sum, i) => sum + i.unit_price * Number(i.quantity), 0) * Math.max(1, days.value));
const total = computed(() => subtotal.value - Number(form.discount));
const delta = computed(() => total.value - props.rental.total_amount);
watch([total, () => form.payment_method], () => { form.payment_confirmed = false; });
const valid = computed(() => Number.isInteger(days.value) && days.value >= 0 && days.value <= 366 && form.items.length > 0 && form.items.length <= 100 && form.items.every(i => Number.isInteger(Number(i.quantity)) && Number(i.quantity) >= 1 && Number(i.quantity) <= 1000000) && Number.isInteger(Number(form.discount)) && Number(form.discount) >= 0 && total.value >= 0 && subtotal.value <= 1000000000000 && (delta.value === 0 || (form.payment_confirmed && form.payment_method)) && form.stock_confirmed && form.reason.trim() && (Number(form.discount) === 0 || form.discount_reason.trim()));
function add(p: Product) { const line = form.items.find(i => i.product_ulid === p.ulid); if (line) line.quantity = Number(line.quantity) + 1; else { const old = props.rental.items.find(i => i.product_snapshot.ulid === p.ulid); form.items.push({ product_ulid: p.ulid, quantity: 1, name: old?.product_snapshot.name ?? p.name, unit_price: old?.unit_price ?? p.rental_price }); } }
function submit() { if (!valid.value || form.processing) return; form.transform(data => ({ ...data, expected_total: total.value, payment_method: delta.value === 0 ? null : data.payment_method, items: data.items.map(i => ({ product_ulid: i.product_ulid, quantity: Number(i.quantity) })) })).patch(update({ rental: props.rental.ulid }).url, { preserveScroll: true, onSuccess: () => { open.value = false; }, onError: () => toast.error('Perubahan ditolak. Periksa pesan validasi.') }); }
</script>
<template>
    <Dialog :open="open" @update:open="v => { if (!form.processing) open = v }"><DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-2xl"><DialogHeader><DialogTitle>Edit transaksi</DialogTitle><DialogDescription>Harga barang lama dipertahankan. Selisih wajib diselesaikan secara manual sebelum koreksi disimpan.</DialogDescription></DialogHeader>
        <form class="space-y-4" @submit.prevent="submit">
            <fieldset :disabled="form.processing" class="space-y-4">
                <div class="grid gap-3 sm:grid-cols-2"><div class="space-y-2"><Label for="edit-pickup" required>Tanggal ambil</Label><Input id="edit-pickup" v-model="form.pickup_date" type="date" required /></div><div class="space-y-2"><Label for="edit-due" required>Tanggal kembali</Label><Input id="edit-due" v-model="form.due_date" type="date" :min="form.pickup_date" required /></div></div>
                <div class="space-y-2"><h3 class="font-medium">Barang</h3><div v-for="(item, i) in form.items" :key="item.product_ulid" class="flex flex-wrap items-center gap-2 rounded-md border p-2"><div class="min-w-0 flex-1"><p class="break-words text-sm">{{ item.name }}</p><p class="text-xs text-muted-foreground">{{ rupiah(item.unit_price) }}/hari</p></div><Input v-model="item.quantity" :aria-label="`Jumlah ${item.name}`" type="number" min="1" max="1000000" required class="w-24" /><Button type="button" variant="ghost" size="sm" @click="form.items.splice(i, 1)">Hapus</Button></div></div>
                <ProductPicker v-if="open" :cart="[]" :disabled="form.processing" @add="add" />
                <div class="space-y-2"><Label for="edit-discount" required>Diskon (Rp)</Label><Input id="edit-discount" v-model="form.discount" type="number" min="0" required /></div>
                <div v-if="Number(form.discount)>0" class="space-y-2"><Label for="edit-discount-reason" required>Alasan diskon</Label><Input id="edit-discount-reason" v-model="form.discount_reason" maxlength="500" required /></div>
                <div class="space-y-2"><Label for="edit-notes">Catatan</Label><textarea id="edit-notes" v-model="form.notes" maxlength="1000" class="w-full rounded-md border bg-background p-2 text-sm" rows="2" /></div>
                <div class="space-y-2"><Label for="edit-reason" required>Alasan koreksi</Label><textarea id="edit-reason" v-model="form.reason" required maxlength="500" class="w-full rounded-md border bg-background p-2 text-sm" rows="2" /></div>
            <label class="flex items-start gap-2 text-sm"><input v-model="form.stock_confirmed" type="checkbox" required /><span>Saya telah memeriksa barang secara fisik; stok yang dilepas memang tersedia. <span class="text-destructive">*</span></span></label>
            </fieldset>
            <div class="rounded-md border p-3 text-sm"><p>Subtotal baru: {{ rupiah(subtotal || 0) }}</p><p>Total dibayar sebelumnya: {{ rupiah(rental.total_amount) }}</p><p class="font-medium">Total baru: {{ rupiah(total || 0) }}</p><p v-if="delta !== 0" class="font-medium">{{ delta > 0 ? 'Tambahan pembayaran' : 'Refund' }}: {{ rupiah(Math.abs(delta)) }}</p></div>
            <fieldset v-if="delta !== 0 && total >= 0" :disabled="form.processing" class="space-y-2 rounded-md border p-3">
                <Label for="adjustment-method" required>Metode {{ delta > 0 ? 'pembayaran tambahan' : 'refund' }}</Label>
                <select id="adjustment-method" v-model="form.payment_method" required class="w-full rounded-md border bg-background p-2 text-sm"><option value="" disabled>Pilih metode</option><option v-for="m in paymentMethods" :key="m.code" :value="m.code">{{ m.name }}</option></select>
                <label class="flex items-start gap-2 text-sm"><input v-model="form.payment_confirmed" type="checkbox" required /><span>Saya mengonfirmasi {{ delta > 0 ? 'tambahan pembayaran telah diterima' : 'refund telah dikembalikan' }} sebesar {{ rupiah(Math.abs(delta)) }} secara manual. <span class="text-destructive">*</span></span></label>
            </fieldset>
            <ul v-if="Object.keys(form.errors).length" role="alert" class="space-y-1 text-sm text-destructive"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul>
            <DialogFooter><Button type="button" variant="outline" :disabled="form.processing" @click="open=false">Batal</Button><Button type="submit" :disabled="!valid || form.processing">Simpan koreksi</Button></DialogFooter>
        </form>
    </DialogContent></Dialog>
</template>
