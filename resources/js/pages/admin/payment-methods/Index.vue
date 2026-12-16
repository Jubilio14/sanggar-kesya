<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { dashboard } from '@/routes/admin';
import { index, show, store } from '@/routes/admin/payment-methods';
import { toast } from 'vue-sonner';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Metode Pembayaran', href: index() }] } });
type Method = { ulid: string; name: string; is_active: boolean; sort_order: number };
defineProps<{ rows: { data: Method[]; total: number; prev_page_url: string | null; next_page_url: string | null }; active_count: number }>();
const opened = ref(false);
const form = useForm({ name: '', sort_order: 100, reason: '' });
function add() { form.reset(); form.clearErrors(); opened.value = true; }
function submit() {
    if (form.processing) return;
    form.post(store().url, { onSuccess: () => { opened.value = false; }, onError: () => toast.error('Periksa kembali data metode pembayaran.') });
}
</script>
<template>
    <Head title="Metode Pembayaran" />
    <main class="min-w-0 space-y-4 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-xl font-semibold">Metode Pembayaran</h1><p class="text-sm text-muted-foreground">Kelola pilihan pembayaran dan refund yang tersedia di kasir.</p></div><Button @click="add">Tambah metode</Button></header>
        <p v-if="active_count === 0" role="alert" class="rounded-md border border-amber-500 p-3 text-sm">Tidak ada metode aktif. Pembayaran dan refund berbayar tidak dapat diproses sampai metode diaktifkan.</p>
        <p class="text-sm text-muted-foreground">{{ active_count }} metode aktif · {{ rows.total }} total</p>
        <section class="divide-y rounded-lg border">
            <Link v-for="method in rows.data" :key="method.ulid" :href="show(method.ulid)" class="flex cursor-pointer flex-wrap items-center justify-between gap-3 p-4 hover:bg-muted/50">
                <div class="min-w-0 break-words"><p class="font-medium">{{ method.name }}</p><p class="text-xs text-muted-foreground">Urutan {{ method.sort_order }}</p></div>
                <div class="flex items-center gap-3"><span :class="method.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'" class="text-sm">{{ method.is_active ? 'Aktif' : 'Nonaktif' }}</span><span class="text-sm underline">Detail</span></div>
            </Link>
            <p v-if="!rows.data.length" class="p-4 text-sm text-muted-foreground">Belum ada metode pembayaran.</p>
        </section>
        <div class="flex gap-2"><Button v-if="rows.prev_page_url" variant="outline" as-child><Link :href="rows.prev_page_url">Sebelumnya</Link></Button><Button v-if="rows.next_page_url" variant="outline" as-child><Link :href="rows.next_page_url">Berikutnya</Link></Button></div>
        <Dialog v-model:open="opened"><DialogContent class="max-h-[90dvh] overflow-auto"><DialogHeader><DialogTitle>Tambah metode pembayaran</DialogTitle><DialogDescription>Metode baru langsung aktif. Kode internal dibuat otomatis.</DialogDescription></DialogHeader>
            <form class="space-y-4" @submit.prevent="submit">
                <div class="space-y-2"><Label for="method-name" required>Nama</Label><Input id="method-name" v-model="form.name" required maxlength="120" placeholder="Contoh: Transfer BCA"/><InputError :message="form.errors.name"/></div>
                <div class="space-y-2"><Label for="method-order" required>Urutan</Label><Input id="method-order" v-model.number="form.sort_order" type="number" min="0" max="9999" step="1" required/><p class="text-xs text-muted-foreground">Angka lebih kecil tampil lebih dulu. Urutan sama diurutkan berdasarkan nama.</p><InputError :message="form.errors.sort_order"/></div>
                <div class="space-y-2"><Label for="method-reason" required>Alasan penambahan</Label><textarea id="method-reason" v-model="form.reason" required maxlength="500" rows="2" class="w-full rounded-md border bg-background p-2 text-sm"/><InputError :message="form.errors.reason"/></div>
                <Button type="submit" :disabled="form.processing">Simpan</Button>
            </form>
        </DialogContent></Dialog>
    </main>
</template>
