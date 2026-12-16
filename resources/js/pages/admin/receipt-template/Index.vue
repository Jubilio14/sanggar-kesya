<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import { dashboard } from '@/routes/admin';
import { show, update } from '@/routes/admin/receipt-template';
import { toast } from 'vue-sonner';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Template Nota', href: show() }] } });
type Settings = { store_name: string; store_address: string; store_phone: string; footer: string; body: string; paper_width: number; font_size: number; alignment: 'left' | 'center'; revision: number };
type Entry = { id: number; action: string; before: Settings | null; after: Settings; actor_snapshot: { name: string; username: string } | null; reason: string; created_at: string };
const props = defineProps<{ settings: Settings; variables: string[]; requiredVariables: string[]; defaults: Settings; sample: Record<string, string>; histories: { data: Entry[]; total: number; prev_page_url: string | null; next_page_url: string | null } }>();
const form = useForm({ ...props.settings, reason: '' });
const bodyInput = ref<HTMLTextAreaElement | null>(null);
const preview = computed(() => {
    const values: Record<string, string> = { ...props.sample, store_name: form.store_name, store_address: form.store_address, store_phone: form.store_phone, footer: form.footer };
    return form.body.replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (token, name: string) => values[name] ?? token);
});
function token(key: string) { return '{{ ' + key + ' }}'; }
function insert(key: string) {
    const input = bodyInput.value;
    const start = input?.selectionStart ?? form.body.length;
    const end = input?.selectionEnd ?? start;
    form.body = form.body.slice(0, start) + token(key) + form.body.slice(end);
}
function restoreDefaults() {
    Object.assign(form, { ...props.defaults, revision: props.settings.revision, reason: '' });
}
function submit() {
    if (form.processing) return;
    form.patch(update().url, { preserveScroll: true, onSuccess: () => { Object.assign(form, props.settings, { reason: '' }); form.defaults({ ...props.settings, reason: '' }); }, onError: () => toast.error('Template belum dapat disimpan. Periksa validasi.') });
}
</script>
<template>
    <Head title="Template Nota" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <header><h1 class="text-xl font-semibold">Template Nota</h1><p class="text-sm text-muted-foreground">Atur isi dan tampilan nota. Template aktif versi {{ settings.revision }} digunakan saat mencetak atau mencetak ulang.</p></header>
        <div class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <form class="min-w-0 space-y-4 rounded-lg border p-4" @submit.prevent="submit">
                <div class="space-y-2"><Label for="store-name" required>Nama usaha</Label><Input id="store-name" v-model="form.store_name" required maxlength="100" /><InputError :message="form.errors.store_name" /></div>
                <div class="space-y-2"><Label for="store-address">Alamat usaha</Label><Input id="store-address" v-model="form.store_address" maxlength="250" /><InputError :message="form.errors.store_address" /></div>
                <div class="space-y-2"><Label for="store-phone">Nomor kontak usaha</Label><Input id="store-phone" v-model="form.store_phone" maxlength="50" /><InputError :message="form.errors.store_phone" /></div>
                <div class="space-y-2"><Label for="footer">Teks penutup</Label><textarea id="footer" v-model="form.footer" rows="2" maxlength="500" class="w-full rounded-md border bg-background p-2 text-sm" /><InputError :message="form.errors.footer" /></div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="space-y-2"><Label for="width" required>Lebar kertas</Label><select id="width" v-model.number="form.paper_width" required class="w-full rounded-md border bg-background p-2 text-sm"><option :value="58">58 mm</option><option :value="80">80 mm</option></select><InputError :message="form.errors.paper_width" /></div>
                    <div class="space-y-2"><Label for="font" required>Ukuran font</Label><Input id="font" v-model.number="form.font_size" type="number" min="9" max="14" required /><InputError :message="form.errors.font_size" /></div>
                    <div class="space-y-2"><Label for="alignment" required>Perataan</Label><select id="alignment" v-model="form.alignment" required class="w-full rounded-md border bg-background p-2 text-sm"><option value="left">Kiri</option><option value="center">Tengah</option></select><InputError :message="form.errors.alignment" /></div>
                </div>
                <div class="space-y-2"><Label for="body" required>Isi template</Label><p class="text-xs text-muted-foreground">Teks biasa; variabel diisi otomatis. Variabel bertanda * wajib ada.</p><textarea id="body" ref="bodyInput" v-model="form.body" rows="18" maxlength="4000" required class="w-full rounded-md border bg-background p-2 font-mono text-xs" /><InputError :message="form.errors.body" /></div>
                <div class="flex flex-wrap gap-1"><Button v-for="key in variables" :key="key" size="sm" variant="outline" type="button" @click="insert(key)">{{ token(key) }}<span v-if="requiredVariables.includes(key)" class="text-red-600">*</span></Button></div>
                <div class="space-y-2"><Label for="reason" required>Alasan perubahan</Label><textarea id="reason" v-model="form.reason" rows="2" maxlength="500" required class="w-full rounded-md border bg-background p-2 text-sm" /><InputError :message="form.errors.reason" /><InputError :message="form.errors.revision" /></div>
                <div class="flex flex-wrap gap-2"><Button type="submit" :disabled="form.processing">Simpan template</Button><Button type="button" variant="outline" :disabled="form.processing" @click="restoreDefaults">Gunakan template awal</Button></div>
            </form>
            <section class="min-w-0 space-y-3 rounded-lg border p-4"><h2 class="font-semibold">Preview nota</h2><p class="text-xs text-muted-foreground">Data contoh, belum menyimpan perubahan.</p><div class="overflow-auto rounded-md bg-muted p-3"><div class="mx-auto bg-white p-3 text-black" :style="{ width: `${form.paper_width}mm`, maxWidth: '100%' }"><pre class="m-0 whitespace-pre-wrap break-words font-mono" :style="{ fontSize: `${form.font_size}px`, lineHeight: 1.35, textAlign: form.alignment, overflowWrap: 'anywhere' }">{{ preview }}</pre></div></div></section>
        </div>
        <section class="space-y-3"><h2 class="font-semibold">Riwayat template ({{ histories.total }})</h2><article v-for="entry in histories.data" :key="entry.id" class="space-y-2 rounded-lg border p-4 text-sm"><p class="font-medium">Versi {{ entry.after.revision }} · {{ entry.actor_snapshot?.name ?? 'Sistem' }}</p><p class="text-muted-foreground">{{ new Date(entry.created_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' }) }} WIB · {{ entry.reason }}</p><details><summary class="cursor-pointer">Lihat snapshot sebelum / sesudah</summary><div class="mt-2 grid gap-2 md:grid-cols-2"><div><p class="font-medium">Sebelum</p><pre class="whitespace-pre-wrap break-all text-xs">{{ entry.before ? JSON.stringify(entry.before, null, 2) : '—' }}</pre></div><div><p class="font-medium">Sesudah</p><pre class="whitespace-pre-wrap break-all text-xs">{{ JSON.stringify(entry.after, null, 2) }}</pre></div></div></details></article><div class="flex gap-2"><Button v-if="histories.prev_page_url" variant="outline" as-child><Link :href="histories.prev_page_url" preserve-scroll>Sebelumnya</Link></Button><Button v-if="histories.next_page_url" variant="outline" as-child><Link :href="histories.next_page_url" preserve-scroll>Berikutnya</Link></Button></div></section>
    </main>
</template>
