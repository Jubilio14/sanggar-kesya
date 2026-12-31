<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Pencil, Wallet, Power } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { status, store, update } from '@/routes/admin/payment-methods';

type Method = { ulid: string; name: string; is_active: boolean; sort_order: number; revision: number };
const props = defineProps<{ method: Method | null; total: number; perPage: number }>();
const emit = defineEmits<{ close: [] }>();
const view = ref<'detail' | 'edit' | 'status' | 'create'>(props.method ? 'detail' : 'create');
const form = useForm({ name: '', sort_order: '' as number | string, reason: '', revision: 0 });
const state = useForm({ is_active: false, reason: '', revision: 0 });
const busy = computed(() => form.processing || state.processing);
const maxPosition = computed(() => Math.min(9999, props.total + (props.method ? 0 : 1)));
const validPosition = computed(() => Number.isInteger(Number(form.sort_order)) && Number(form.sort_order) >= 1 && Number(form.sort_order) <= maxPosition.value);
const context = computed(() => ({ query: { per_page: props.perPage } }));
const refreshing = ref(false);

function prepareForm() {
    form.clearErrors();
    form.name = props.method?.name ?? '';
    form.sort_order = props.method?.sort_order ?? props.total + 1;
    form.reason = '';
    form.revision = props.method?.revision ?? 0;
}
prepareForm();

function edit() {
    prepareForm();
    view.value = 'edit';
}
function toggle() {
    if (!props.method) return;
    state.clearErrors();
    state.is_active = !props.method.is_active;
    state.reason = '';
    state.revision = props.method.revision;
    view.value = 'status';
}
function save() {
    if (busy.value || !validPosition.value || !form.name.trim() || form.errors.revision) return;
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toast.error('Periksa kembali data metode pembayaran.'),
    };
    form.transform(data => ({
        name: data.name, sort_order: Number(data.sort_order), reason: data.reason,
        ...(props.method ? { revision: data.revision } : {}),
    }));
    if (props.method) form.patch(update(props.method.ulid, context.value).url, options);
    else form.post(store(context.value).url, options);
}
function saveStatus() {
    if (!props.method || busy.value || state.errors.revision) return;
    state.patch(status(props.method.ulid, context.value).url, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => toast.error('Status belum disimpan.'),
    });
}
function reloadDetail() {
    if (refreshing.value) return;
    refreshing.value = true;
    router.reload({
        onSuccess: () => { prepareForm(); state.clearErrors(); view.value = props.method ? 'detail' : 'create'; },
        onFinish: () => { refreshing.value = false; },
    });
}
function dismiss() {
    if (!busy.value && !refreshing.value) emit('close');
}
const title = computed(() => ({
    detail: 'Detail metode pembayaran',
    edit: 'Edit metode pembayaran',
    create: 'Tambah metode pembayaran',
    status: props.method?.is_active ? 'Nonaktifkan metode?' : 'Aktifkan metode?',
})[view.value]);
</script>

<template>
    <Dialog :open="true" @update:open="value => { if (!value) dismiss() }">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-md" :show-close-button="!busy && !refreshing">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription v-if="view === 'create'">Metode baru langsung tersedia di kasir.</DialogDescription>
                <DialogDescription v-else-if="view === 'edit'">Nama dan urutan berlaku untuk pembayaran berikutnya.</DialogDescription>
                <DialogDescription v-else-if="view === 'status'">{{ method?.is_active ? 'Metode tidak lagi dapat dipilih di kasir.' : 'Metode kembali tersedia di kasir.' }} Transaksi lama tetap tersimpan.</DialogDescription>
                <DialogDescription v-else class="sr-only">Informasi metode pembayaran dan pengelolaannya.</DialogDescription>
            </DialogHeader>

            <template v-if="view === 'detail' && method">
                <div class="flex min-w-0 items-center gap-3 rounded-xl border bg-muted/40 p-4">
                    <div class="grid size-12 shrink-0 place-items-center rounded-lg bg-accent text-primary"><Wallet class="size-6" aria-hidden="true" /></div>
                    <div class="min-w-0 flex-1">
                        <h3 class="font-semibold [overflow-wrap:anywhere]">{{ method.name }}</h3>
                        <span class="mt-1 inline-flex items-center gap-1.5 text-xs font-medium" :class="method.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'"><span class="size-1.5 rounded-full bg-current" aria-hidden="true" />{{ method.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </div>
                    <div class="shrink-0 text-right"><p class="text-xs text-muted-foreground">Urutan</p><p class="text-lg font-semibold tabular-nums">{{ method.sort_order }}</p></div>
                </div>
                <DialogFooter class="gap-2 sm:justify-between">
                    <Button type="button" variant="outline" @click="toggle"><Power class="size-4" aria-hidden="true" /> {{ method.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</Button>
                    <Button type="button" @click="edit"><Pencil class="size-4" aria-hidden="true" /> Edit metode</Button>
                </DialogFooter>
            </template>

            <form v-else-if="view === 'create' || view === 'edit'" class="space-y-4" @submit.prevent="save">
                <div class="space-y-1.5">
                    <Label for="method-name" required>Nama metode</Label>
                    <Input id="method-name" v-model="form.name" required maxlength="120" autocomplete="off" placeholder="Contoh: Transfer BCA" :disabled="busy" />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="space-y-1.5">
                    <Label for="method-order" required>Urutan tampil di kasir</Label>
                    <Input id="method-order" v-model="form.sort_order" type="number" min="1" :max="maxPosition" step="1" required :disabled="busy" aria-describedby="method-order-help" />
                    <p id="method-order-help" class="text-xs text-muted-foreground">Posisi 1 sampai {{ maxPosition }}. Metode lain menyesuaikan otomatis.</p>
                    <InputError :message="form.errors.sort_order" />
                </div>
                <div class="space-y-1.5">
                    <Label for="method-reason">{{ view === 'create' ? 'Catatan penambahan (opsional)' : 'Catatan perubahan (opsional)' }}</Label>
                    <textarea id="method-reason" v-model="form.reason" maxlength="500" rows="2" :disabled="busy" class="w-full rounded-md border bg-background p-2.5 text-sm" />
                    <InputError :message="form.errors.reason" />
                </div>
                <InputError :message="form.errors.revision" />
                <Button v-if="form.errors.revision" type="button" variant="outline" :disabled="refreshing" @click="reloadDetail">Muat ulang detail</Button>
                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="busy || refreshing" @click="view === 'edit' ? view = 'detail' : dismiss()"><ArrowLeft v-if="view === 'edit'" class="size-4" aria-hidden="true" /> {{ view === 'edit' ? 'Kembali' : 'Batal' }}</Button>
                    <Button type="submit" :disabled="busy || refreshing || !validPosition || !form.name.trim() || !!form.errors.revision">{{ busy ? 'Menyimpan…' : 'Simpan metode' }}</Button>
                </DialogFooter>
            </form>

            <form v-else-if="method" class="space-y-4" @submit.prevent="saveStatus">
                <p class="rounded-lg border bg-muted/40 p-3 font-medium [overflow-wrap:anywhere]">{{ method.name }}</p>
                <div class="space-y-1.5"><Label for="status-reason">Catatan perubahan status (opsional)</Label><textarea id="status-reason" v-model="state.reason" maxlength="500" rows="2" :disabled="busy" class="w-full rounded-md border bg-background p-2.5 text-sm" /><InputError :message="state.errors.reason" /><InputError :message="state.errors.is_active" /></div>
                <InputError :message="state.errors.revision" />
                <Button v-if="state.errors.revision" type="button" variant="outline" :disabled="refreshing" @click="reloadDetail">Muat ulang detail</Button>
                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="busy || refreshing" @click="view = 'detail'">Kembali</Button>
                    <Button type="submit" :variant="method.is_active ? 'destructive' : 'default'" :disabled="busy || refreshing || !!state.errors.revision">{{ method.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
