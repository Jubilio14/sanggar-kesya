<script setup lang="ts">
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { dashboard } from '@/routes/admin';
import { show, update } from '@/routes/admin/rental-settings';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Pengaturan Penyewaan', href: show() }] } });
type Policy = { late_fee_enabled: boolean; late_fee_mode: 'transaction' | 'item'; late_fee_rate: number; revision: number };
type Entry = { id: number; action: string; before: Policy | null; after: Policy; actor: { name: string; username: string } | null; reason: string; created_at: string };
const props = defineProps<{ settings: Policy; histories: { data: Entry[]; total: number; prev_page_url: string | null; next_page_url: string | null } }>();
const open = ref(false);
const form = useForm({ ...props.settings, reason: '' });
const currency = (value: number) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
const modes = { transaction: 'Per transaksi per hari', item: 'Per unit barang per hari' };
const sample = computed(() => form.late_fee_enabled ? Math.max(0, Number(form.late_fee_rate) || 0) * 2 * (form.late_fee_mode === 'item' ? 3 : 1) : 0);
function edit() {
    Object.assign(form, props.settings, { reason: '' });
    form.clearErrors();
    open.value = true;
}
function close(value: boolean) {
    if (!value && !form.processing) open.value = false;
}
function submit() {
    if (form.processing) return;
    form.patch(update().url, {
        preserveScroll: true,
        onSuccess: () => { open.value = false; },
        onError: () => toast.error('Pengaturan belum dapat disimpan. Periksa pesan validasi.'),
    });
}
function reload() {
    open.value = false;
    router.reload();
}
const labels = { late_fee_enabled: 'Status denda', late_fee_mode: 'Jenis perhitungan', late_fee_rate: 'Nominal denda' } as const;
type Field = keyof typeof labels;
function changes(entry: Entry): Field[] {
    return (Object.keys(labels) as Field[]).filter(key => entry.before?.[key] !== entry.after[key]);
}
function display(policy: Policy | null, key: Field): string {
    if (!policy) return '—';
    if (key === 'late_fee_enabled') return policy.late_fee_enabled ? 'Aktif' : 'Nonaktif';
    if (key === 'late_fee_mode') return modes[policy.late_fee_mode];
    return currency(policy.late_fee_rate);
}
</script>

<template>
    <Head title="Pengaturan Penyewaan" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Pengaturan Penyewaan</h1>
                <p class="text-sm text-muted-foreground">Kelola kebijakan keterlambatan pengembalian barang.</p>
            </div>
            <Button class="w-full sm:w-auto" @click="edit">Edit pengaturan</Button>
        </div>
        <section class="space-y-4 rounded-lg border p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-medium">Denda keterlambatan</h2>
                <span class="rounded border px-2 py-1 text-xs" :class="settings.late_fee_enabled ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'">{{ settings.late_fee_enabled ? 'Aktif' : 'Nonaktif' }}</span>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><p class="text-sm text-muted-foreground">Jenis perhitungan</p><p>{{ modes[settings.late_fee_mode] }}</p></div>
                <div><p class="text-sm text-muted-foreground">Nominal denda</p><p>{{ currency(settings.late_fee_rate) }}</p></div>
            </div>
            <p class="text-sm text-muted-foreground">Kebijakan versi {{ settings.revision }} berlaku untuk transaksi baru saat disimpan. Perubahan tidak berlaku surut. Penagihan denda akan tersedia pada modul pengembalian.</p>
        </section>
        <section class="space-y-3">
            <h2 class="font-semibold">Riwayat perubahan ({{ histories.total }})</h2>
            <article v-for="entry in histories.data" :key="entry.id" class="space-y-3 rounded-lg border p-4">
                <div>
                    <h3 class="font-medium">{{ entry.action === 'created' ? 'Kebijakan awal dibuat' : 'Pengaturan diperbarui' }} · Versi {{ entry.after.revision }}</h3>
                    <p class="break-words text-sm text-muted-foreground">{{ entry.actor ? `${entry.actor.name} (@${entry.actor.username})` : 'Sistem' }} · {{ new Date(entry.created_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' }) }}</p>
                </div>
                <p class="whitespace-pre-wrap break-words text-sm">Alasan: {{ entry.reason }}</p>
                <div v-for="key in changes(entry)" :key="key" class="grid gap-2 border-t pt-2 text-sm sm:grid-cols-3">
                    <strong>{{ labels[key] }}</strong>
                    <div class="min-w-0 break-words"><p class="text-xs text-muted-foreground">Sebelum</p>{{ display(entry.before, key) }}</div>
                    <div class="min-w-0 break-words"><p class="text-xs text-muted-foreground">Sesudah</p>{{ display(entry.after, key) }}</div>
                </div>
            </article>
            <div class="flex flex-wrap gap-2">
                <Button v-if="histories.prev_page_url" as-child variant="outline"><Link :href="histories.prev_page_url">Sebelumnya</Link></Button>
                <Button v-if="histories.next_page_url" as-child variant="outline"><Link :href="histories.next_page_url">Berikutnya</Link></Button>
            </div>
        </section>
    </main>
    <Dialog :open="open" @update:open="close">
        <DialogContent class="max-h-[85dvh] overflow-y-auto" :show-close-button="!form.processing">
            <DialogHeader>
                <DialogTitle>Edit pengaturan penyewaan</DialogTitle>
                <DialogDescription>Perubahan hanya berlaku untuk transaksi baru. Alasan perubahan wajib diisi.</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="submit">
                <div class="flex items-center gap-2">
                    <input id="late-fee-enabled" v-model="form.late_fee_enabled" type="checkbox" class="cursor-pointer" />
                    <Label for="late-fee-enabled" class="cursor-pointer">Aktifkan denda keterlambatan</Label>
                </div>
                <InputError :message="form.errors.late_fee_enabled" />
                <div class="grid gap-2">
                    <Label for="late-fee-mode" required>Jenis perhitungan</Label>
                    <select id="late-fee-mode" v-model="form.late_fee_mode" required class="h-10 w-full cursor-pointer rounded-md border bg-background px-2 text-sm">
                        <option value="transaction">Per transaksi per hari</option><option value="item">Per unit barang per hari</option>
                    </select>
                    <InputError :message="form.errors.late_fee_mode" />
                </div>
                <div class="grid gap-2">
                    <Label for="late-fee-rate" required>Nominal denda (Rp)</Label>
                    <Input id="late-fee-rate" v-model.number="form.late_fee_rate" type="number" :min="form.late_fee_enabled ? 1 : 0" max="1000000000" step="1" required />
                    <InputError :message="form.errors.late_fee_rate" />
                </div>
                <div class="rounded border p-3 text-sm">
                    <p class="text-muted-foreground">Contoh: 2 hari terlambat, 3 unit barang.</p>
                    <p class="mt-1 font-medium">{{ currency(sample) }}</p>
                </div>
                <div class="grid gap-2">
                    <Label for="late-fee-reason" required>Alasan perubahan</Label>
                    <textarea id="late-fee-reason" v-model="form.reason" required maxlength="500" rows="3" class="w-full rounded-md border bg-background p-2 text-sm" />
                    <InputError :message="form.errors.reason" />
                </div>
                <div v-if="form.errors.revision" class="space-y-2">
                    <InputError :message="form.errors.revision" />
                    <Button type="button" variant="outline" @click="reload">Muat ulang pengaturan</Button>
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="form.processing" @click="close(false)">Batal</Button>
                    <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Menyimpan…' : 'Simpan' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
