<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import CustomerFormDialog from '@/components/customers/CustomerFormDialog.vue';
import { dashboard } from '@/routes/admin';
import { index, status } from '@/routes/admin/customers';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Customer', href: index() }] } });
type Customer = { ulid: string; name: string; phone: string; address: string | null; notes: string | null; is_active: boolean };
type Entry = { id: number; action: string; before: Record<string, unknown> | null; after: Record<string, unknown> | null; reason: string | null; actor: { name: string; username: string }; created_at: string };
const props = defineProps<{ customer: Customer; histories: { data: Entry[]; total: number; prev_page_url: string | null; next_page_url: string | null } }>();
const editOpen = ref(false);
const statusOpen = ref(false);
const form = useForm({ is_active: true, reason: '' });
function openStatus() {
    form.reset();
    form.clearErrors();
    form.is_active = !props.customer.is_active;
    statusOpen.value = true;
}
function closeStatus(open: boolean) {
    if (!open && !form.processing) statusOpen.value = false;
}
function submitStatus() {
    if (form.processing) return;
    form.patch(status({ customer: props.customer.ulid }).url, {
        preserveScroll: true,
        onSuccess: () => { statusOpen.value = false; },
        onError: () => toast.error('Status belum dapat diubah. Periksa pesan validasi.'),
    });
}
const labels: Record<string, string> = { name: 'Nama', phone: 'Nomor HP', address: 'Alamat', notes: 'Catatan', is_active: 'Status' };
const actions: Record<string, string> = { created: 'Pelanggan dibuat', updated: 'Identitas diperbarui', activated: 'Pelanggan diaktifkan', deactivated: 'Pelanggan dinonaktifkan' };
function changes(entry: Entry) {
    return Object.keys(labels).filter((key) => JSON.stringify(entry.before?.[key] ?? null) !== JSON.stringify(entry.after?.[key] ?? null));
}
function display(key: string, value: unknown): string {
    if (value === null || value === undefined || value === '') return '—';
    return key === 'is_active' ? (value ? 'Aktif' : 'Nonaktif') : String(value);
}
</script>

<template>
    <Head :title="`Customer — ${customer.name}`" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <Button as-child variant="outline"><Link :href="index()">Kembali</Link></Button>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="break-words text-xl font-semibold">{{ customer.name }}</h1>
                <p class="text-sm text-muted-foreground">{{ customer.is_active ? 'Aktif' : 'Nonaktif' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" @click="editOpen = true">Edit identitas</Button>
                <Button variant="outline" @click="openStatus">{{ customer.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</Button>
            </div>
        </div>
        <section class="grid gap-4 rounded-lg border p-4 sm:grid-cols-2">
            <div><p class="text-sm text-muted-foreground">Nomor HP</p><p class="break-words">{{ customer.phone }}</p></div>
            <div><p class="text-sm text-muted-foreground">Alamat</p><p class="whitespace-pre-wrap break-words">{{ customer.address || '—' }}</p></div>
            <div class="sm:col-span-2"><p class="text-sm text-muted-foreground">Catatan</p><p class="whitespace-pre-wrap break-words">{{ customer.notes || '—' }}</p></div>
        </section>
        <section class="rounded-lg border p-4">
            <h2 class="font-medium">Riwayat penyewaan</h2>
            <p class="mt-1 text-sm text-muted-foreground">Akan tersedia setelah modul penyewaan diimplementasikan.</p>
        </section>
        <section class="space-y-3">
            <h2 class="font-semibold">Riwayat perubahan ({{ histories.total }})</h2>
            <article v-for="entry in histories.data" :key="entry.id" class="space-y-3 rounded-lg border p-4">
                <div>
                    <h3 class="font-medium">{{ actions[entry.action] ?? entry.action }}</h3>
                    <p class="break-words text-sm text-muted-foreground">{{ entry.actor.name }} (@{{ entry.actor.username }}) · {{ new Date(entry.created_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' }) }}</p>
                </div>
                <p v-if="entry.reason" class="break-words text-sm">Alasan: {{ entry.reason }}</p>
                <div v-for="key in changes(entry)" :key="key" class="grid gap-2 border-t pt-2 text-sm sm:grid-cols-3">
                    <strong>{{ labels[key] }}</strong>
                    <div class="min-w-0 break-words whitespace-pre-wrap"><p class="text-xs text-muted-foreground">Sebelum</p>{{ display(key, entry.before?.[key]) }}</div>
                    <div class="min-w-0 break-words whitespace-pre-wrap"><p class="text-xs text-muted-foreground">Sesudah</p>{{ display(key, entry.after?.[key]) }}</div>
                </div>
            </article>
            <p v-if="!histories.data.length" class="rounded border p-4 text-sm text-muted-foreground">Belum ada riwayat.</p>
            <div class="flex flex-wrap gap-2">
                <Button v-if="histories.prev_page_url" as-child variant="outline"><Link :href="histories.prev_page_url">Sebelumnya</Link></Button>
                <Button v-if="histories.next_page_url" as-child variant="outline"><Link :href="histories.next_page_url">Berikutnya</Link></Button>
            </div>
        </section>
    </main>
    <CustomerFormDialog v-model:open="editOpen" :customer="customer" />
    <Dialog :open="statusOpen" @update:open="closeStatus">
        <DialogContent class="max-h-[85dvh] overflow-y-auto" :show-close-button="!form.processing">
            <DialogHeader>
                <DialogTitle>{{ form.is_active ? 'Aktifkan pelanggan?' : 'Nonaktifkan pelanggan?' }}</DialogTitle>
                <DialogDescription>Data dan riwayat pelanggan tetap tersimpan.</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="submitStatus">
                <div class="grid gap-2">
                    <Label for="customer-status-reason" required>Alasan</Label>
                    <textarea id="customer-status-reason" v-model="form.reason" required maxlength="500" rows="3" class="w-full rounded-md border bg-background p-2 text-sm" />
                    <InputError :message="form.errors.reason" />
                    <InputError :message="form.errors.is_active" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="form.processing" @click="closeStatus(false)">Batal</Button>
                    <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Menyimpan…' : 'Konfirmasi' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
