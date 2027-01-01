<script setup lang="ts">
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { errorText, posApi, PosApiError } from '@/lib/posApi';
import { affiliationPayload, type Affiliation, type Customer } from '@/lib/rentalPos';
import InstitutionPicker from '@/components/customers/InstitutionPicker.vue';
import { store } from '@/routes/pos/customers';
const props = defineProps<{ open: boolean; seed: string }>();
const emit = defineEmits<{ 'update:open': [value: boolean]; created: [customer: Customer]; uncertain: [phone: string] }>();
const affiliation = ref<Affiliation>({});
const form = reactive({ name: '', phone: '', address: '', notes: '' });
const errors = ref<Record<string, string[]>>({});
const message = ref('');
const processing = ref(false);
const uncertain = ref(false);
watch(() => props.open, (open) => {
    if (!open) return;
    affiliation.value = {};
    Object.assign(form, { name: '', phone: '', address: '', notes: '' });
    if (/^[+\d\s().-]+$/.test(props.seed)) form.phone = props.seed;
    else form.name = props.seed;
    errors.value = {}; message.value = ''; uncertain.value = false;
});
function close(open: boolean) {
    if (!open && !processing.value) {
        if (uncertain.value) emit('uncertain', form.phone);
        emit('update:open', false);
    }
}
async function submit() {
    if (processing.value || uncertain.value) return;
    processing.value = true; errors.value = {}; message.value = '';
    try {
        const customer = await posApi<Customer>(store().url, { ...form, ...affiliationPayload(affiliation.value) });
        emit('created', customer); emit('update:open', false);
        toast.success('Pelanggan ditambahkan dan dipilih.');
    } catch (err) {
        if (err instanceof PosApiError) errors.value = err.errors;
        uncertain.value = !(err instanceof PosApiError && [401, 403, 419, 422, 429].includes(err.status));
        message.value = uncertain.value ? 'Penyimpanan belum dapat dipastikan. Tutup modal dan cari nomor HP terlebih dahulu agar tidak membuat customer ganda.' : errorText(err);
        toast.error(message.value);
    } finally { processing.value = false; }
}
</script>
<template>
    <Dialog :open="open" @update:open="close">
        <DialogContent class="flex flex-col overflow-hidden max-h-[85dvh] " :show-close-button="!processing">
            <DialogHeader class="shrink-0">
            <DialogTitle>Tambah pelanggan</DialogTitle>
            <DialogDescription>Pelanggan baru langsung dipilih tanpa menghapus keranjang.</DialogDescription>
            </DialogHeader>
            <form class="flex min-h-0 flex-col gap-3" @submit.prevent="submit"><ScrollRegion label="Isi form kasir" viewport-class="min-h-0"><div class="space-y-4 p-0.5">
                <fieldset :disabled="processing || uncertain" class="space-y-3"><InstitutionPicker v-model="affiliation" :disabled="processing || uncertain" />
                    <div class="grid gap-2">
                    <Label for="pos-customer-name" required>Nama pelanggan / kontak</Label>
                    <Input id="pos-customer-name" v-model="form.name" required maxlength="160" />
                    <InputError :message="errors.name?.[0]" />
                    </div>
                    <div class="grid gap-2">
                    <Label for="pos-customer-phone" required>Nomor HP</Label>
                    <Input id="pos-customer-phone" v-model="form.phone" required type="tel" maxlength="32" />
                    <InputError :message="errors.phone?.[0]" />
                    </div>
                    <div class="grid gap-2">
                    <Label for="pos-customer-address">Alamat</Label>
                    <textarea id="pos-customer-address" v-model="form.address" maxlength="500" rows="2" class="rounded-md border bg-background p-2 text-sm" />
                    <InputError :message="errors.address?.[0]" />
                    </div>
                    <div class="grid gap-2">
                    <Label for="pos-customer-notes">Catatan</Label>
                    <textarea id="pos-customer-notes" v-model="form.notes" maxlength="1000" rows="2" class="rounded-md border bg-background p-2 text-sm" />
                    <InputError :message="errors.notes?.[0]" />
                    </div>
                </fieldset>
                <p v-if="message" role="alert" class="text-sm text-destructive">{{ message }}</p>
                </div></ScrollRegion><DialogFooter class="shrink-0">
                <Button type="button" variant="outline" :disabled="processing" @click="close(false)">Batal</Button>
                <Button type="submit" :disabled="processing || uncertain">{{ processing ? 'Menyimpan…' : 'Simpan & pilih' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
