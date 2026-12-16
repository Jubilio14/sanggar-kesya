<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { dashboard } from '@/routes/admin';
import { index, update, status } from '@/routes/admin/payment-methods';
import { toast } from 'vue-sonner';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Metode Pembayaran', href: index() }] } });
type Method = { ulid: string; name: string; is_active: boolean; sort_order: number; revision: number };
type Snapshot = { name: string; is_active: boolean; sort_order?: number };
type History = { id: number; action: string; actor: { name: string; username: string } | null; before: Snapshot | null; after: Snapshot; reason: string | null; created_at: string | null };
const props = defineProps<{ method: Method; histories: { data: History[]; total: number; prev_page_url: string | null; next_page_url: string | null } }>();
const editing = ref(false), confirming = ref(false);
const form = useForm({ name: props.method.name, sort_order: props.method.sort_order, revision: props.method.revision, reason: '' });
const state = useForm({ is_active: !props.method.is_active, revision: props.method.revision, reason: '' });
function edit() { Object.assign(form, { name: props.method.name, sort_order: props.method.sort_order, revision: props.method.revision, reason: '' }); form.clearErrors(); editing.value = true; }
function toggle() { Object.assign(state, { is_active: !props.method.is_active, revision: props.method.revision, reason: '' }); state.clearErrors(); confirming.value = true; }
function save() { if (!form.processing) form.patch(update(props.method.ulid).url, { preserveScroll: true, onSuccess: () => { editing.value = false; }, onError: () => toast.error('Perubahan belum disimpan.') }); }
function saveStatus() { if (!state.processing) state.patch(status(props.method.ulid).url, { preserveScroll: true, onSuccess: () => { confirming.value = false; }, onError: () => toast.error('Status belum disimpan.') }); }
const actions: Record<string, string> = { created: 'Metode dibuat', updated: 'Metode diperbarui', activated: 'Metode diaktifkan', deactivated: 'Metode dinonaktifkan' };
function snapshot(data: Snapshot | null) { return data ? `${data.name} · ${data.is_active ? 'Aktif' : 'Nonaktif'} · Urutan: ${data.sort_order ?? 'belum dicatat'}` : '—'; }
</script>
<template>
    <Head :title="method.name" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <Button variant="outline" as-child><Link :href="index()">Kembali ke daftar</Link></Button>
        <section class="space-y-3 rounded-lg border p-4"><div class="flex flex-wrap items-center justify-between gap-3"><div class="min-w-0 break-words"><h1 class="text-xl font-semibold">{{ method.name }}</h1><p class="text-sm text-muted-foreground">{{ method.is_active ? 'Aktif' : 'Nonaktif' }} · Urutan {{ method.sort_order }}</p></div><div class="flex flex-wrap gap-2"><Button variant="outline" @click="edit">Edit</Button><Button :variant="method.is_active ? 'destructive' : 'default'" @click="toggle">{{ method.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</Button></div></div><p class="text-sm text-muted-foreground">Perubahan tidak mengubah nama metode yang sudah tercatat pada transaksi dan ledger lama.</p></section>
        <section class="space-y-3"><h2 class="font-semibold">Riwayat perubahan ({{ histories.total }})</h2><article v-for="entry in histories.data" :key="entry.id" class="space-y-2 rounded-lg border p-4 text-sm"><p class="font-medium">{{ actions[entry.action] ?? entry.action }}</p><p class="text-muted-foreground">{{ entry.actor?.name ?? 'Sistem' }} · {{ entry.created_at ? new Date(entry.created_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' }) + ' WIB' : '—' }}</p><p class="break-words">Alasan: {{ entry.reason ?? '—' }}</p><dl class="grid gap-2 sm:grid-cols-2"><div><dt class="text-muted-foreground">Sebelum</dt><dd class="break-words">{{ snapshot(entry.before) }}</dd></div><div><dt class="text-muted-foreground">Sesudah</dt><dd class="break-words">{{ snapshot(entry.after) }}</dd></div></dl></article><div class="flex gap-2"><Button v-if="histories.prev_page_url" variant="outline" as-child><Link :href="histories.prev_page_url" preserve-scroll>Sebelumnya</Link></Button><Button v-if="histories.next_page_url" variant="outline" as-child><Link :href="histories.next_page_url" preserve-scroll>Berikutnya</Link></Button></div></section>
        <Dialog v-model:open="editing"><DialogContent class="max-h-[90dvh] overflow-auto"><DialogHeader><DialogTitle>Edit metode pembayaran</DialogTitle><DialogDescription>Nama dan urutan baru berlaku untuk pembayaran selanjutnya.</DialogDescription></DialogHeader><form class="space-y-4" @submit.prevent="save">
            <div class="space-y-2"><Label for="edit-name" required>Nama</Label><Input id="edit-name" v-model="form.name" required maxlength="120"/><InputError :message="form.errors.name"/></div>
            <div class="space-y-2"><Label for="edit-order" required>Urutan</Label><Input id="edit-order" v-model.number="form.sort_order" type="number" min="0" max="9999" step="1" required/><InputError :message="form.errors.sort_order"/></div>
            <div class="space-y-2"><Label for="edit-reason" required>Alasan perubahan</Label><textarea id="edit-reason" v-model="form.reason" rows="2" maxlength="500" required class="w-full rounded-md border bg-background p-2 text-sm"/><InputError :message="form.errors.reason"/><InputError :message="form.errors.revision"/></div><Button type="submit" :disabled="form.processing">Simpan</Button>
        </form></DialogContent></Dialog>
        <Dialog v-model:open="confirming"><DialogContent><DialogHeader><DialogTitle>{{ method.is_active ? 'Nonaktifkan' : 'Aktifkan' }} metode?</DialogTitle><DialogDescription>{{ method.is_active ? 'Metode tidak dapat dipilih pada pembayaran atau refund berikutnya. Riwayat lama tetap tersimpan.' : 'Metode kembali tersedia di kasir.' }}</DialogDescription></DialogHeader><form class="space-y-4" @submit.prevent="saveStatus"><div class="space-y-2"><Label for="status-reason" required>Alasan perubahan status</Label><textarea id="status-reason" v-model="state.reason" required maxlength="500" rows="2" class="w-full rounded-md border bg-background p-2 text-sm"/><InputError :message="state.errors.reason"/><InputError :message="state.errors.is_active"/><InputError :message="state.errors.revision"/></div><Button type="submit" :variant="method.is_active ? 'destructive' : 'default'" :disabled="state.processing">Konfirmasi</Button></form></DialogContent></Dialog>
    </main>
</template>
