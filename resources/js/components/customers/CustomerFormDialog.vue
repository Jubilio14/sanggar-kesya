<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { store, update } from '@/routes/admin/customers';

type Customer = { ulid: string; name: string; phone: string; address: string | null; notes: string | null; is_active: boolean };
const props = defineProps<{ open: boolean; customer?: Customer | null }>();
const emit = defineEmits<{ 'update:open': [value: boolean] }>();
const form = useForm({ name: '', phone: '', address: '', notes: '' });
watch(() => props.open, (open) => {
    if (!open) return;
    form.reset();
    form.clearErrors();
    if (props.customer) {
        form.name = props.customer.name;
        form.phone = props.customer.phone;
        form.address = props.customer.address ?? '';
        form.notes = props.customer.notes ?? '';
    }
}, { immediate: true });
function close(open: boolean) {
    if (!open && !form.processing) emit('update:open', false);
}
function submit() {
    if (form.processing) return;
    const options = {
        preserveScroll: !!props.customer,
        onSuccess: () => emit('update:open', false),
        onError: () => toast.error('Data belum dapat disimpan. Periksa pesan validasi.'),
    };
    if (props.customer) form.patch(update({ customer: props.customer.ulid }).url, options);
    else form.post(store().url, options);
}
</script>

<template>
    <Dialog :open="open" @update:open="close">
        <DialogContent class="max-h-[85dvh] overflow-y-auto" :show-close-button="!form.processing">
            <DialogHeader>
                <DialogTitle>{{ customer ? 'Edit pelanggan' : 'Tambah pelanggan' }}</DialogTitle>
                <DialogDescription>Nama dan nomor HP wajib diisi. Alamat dan catatan opsional.</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="customer-name" required>Nama pelanggan</Label>
                    <Input id="customer-name" v-model="form.name" required maxlength="160" autocomplete="off" />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="customer-phone" required>Nomor HP</Label>
                    <Input id="customer-phone" v-model="form.phone" required type="tel" maxlength="32" placeholder="08xxxxxxxxxx" autocomplete="off" />
                    <InputError :message="form.errors.phone" />
                </div>
                <div class="grid gap-2">
                    <Label for="customer-address">Alamat</Label>
                    <textarea id="customer-address" v-model="form.address" rows="2" maxlength="500" class="w-full rounded-md border bg-background p-2 text-sm" />
                    <InputError :message="form.errors.address" />
                </div>
                <div class="grid gap-2">
                    <Label for="customer-notes">Catatan</Label>
                    <textarea id="customer-notes" v-model="form.notes" rows="3" maxlength="1000" class="w-full rounded-md border bg-background p-2 text-sm" />
                    <InputError :message="form.errors.notes" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="form.processing" @click="close(false)">Batal</Button>
                    <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Menyimpan…' : 'Simpan' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
