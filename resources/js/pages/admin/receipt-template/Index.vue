<script setup lang="ts">
import type { PageMeta } from '@/lib/pagination';
import PageControls from '@/components/shared/PageControls.vue';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import ReceiptPreview, { type ReceiptSettings, type ReceiptVisual } from '@/components/receipts/ReceiptPreview.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { History, RotateCcw, Save, ReceiptText, Type, ChevronDown } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { dashboard } from '@/routes/admin';
import { show, update } from '@/routes/admin/receipt-template';
import { toast } from 'vue-sonner';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Template Nota', href: show() }] } });
type Entry = { id: number; action: string; before: ReceiptSettings | null; after: ReceiptSettings; actor_snapshot: { name: string; username: string } | null; reason: string | null; created_at: string };
const props = defineProps<{ settings: ReceiptSettings; variables: string[]; requiredVariables: string[]; defaults: ReceiptSettings; sample: Record<string, string>; sampleVisual: ReceiptVisual; histories: PageMeta & { data: Entry[]; total: number; prev_page_url: string | null; next_page_url: string | null } }>();
const form = useForm({ ...props.settings, reason: '' });
const bodyInput = ref<HTMLTextAreaElement | null>(null);
const historyOpen = ref(false);
const confirmReset = ref(false);
const preview = computed(() => {
    const values: Record<string, string> = { ...props.sample, store_name: form.store_name, store_address: form.store_address, store_phone: form.store_phone, footer: form.footer };
    let body = form.body.replace(/^Status sewa\s*:/gim, 'Status pembayaran:');
    const labels: Record<string, string> = { status: 'Status pembayaran', dp_amount: 'DP', settlement_amount: 'Pelunasan', balance_due: 'Sisa pembayaran' };
    const tokens = [...body.matchAll(/\{\{\s*([a-z_]+)\s*\}\}/g)].map(m => m[1]);
    for (const [key, label] of Object.entries(labels)) {
        if (!tokens.includes(key) && !(key === 'status' && tokens.includes('payment_status'))) body += '\n' + label + ': {{ ' + key + ' }}';
    }
    if (!tokens.includes('cash_details')) body += '\n{{ cash_details }}';
    for (const [key, label] of Object.entries({ institution_name: 'Instansi', institution_group_name: 'Unit / bagian', picked_up_by_name: 'Pengambil', returned_by_name: 'Pengembali' })) {
        if (values[key] && !tokens.includes(key)) body += '\n' + label + ': {{ ' + key + ' }}';
    }
    return body.replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (token, name: string) => values[name] ?? token);
});
function token(key: string) { return '{{ ' + key + ' }}'; }
function insert(key: string) {
    const input = bodyInput.value;
    const start = input?.selectionStart ?? form.body.length;
    const end = input?.selectionEnd ?? start;
    form.body = form.body.slice(0, start) + token(key) + form.body.slice(end);
}
function restoreDefaults() {
    // Preserve the store's identity and saved custom body; only reset visual layout settings.
    Object.assign(form, { paper_width: props.defaults.paper_width, font_size: props.defaults.font_size, alignment: props.defaults.alignment, layout_mode: props.defaults.layout_mode });
    confirmReset.value = false;
}
function submit() {
    if (form.processing) return;
    form.patch(update().url, { preserveScroll: true, onSuccess: () => { Object.assign(form, props.settings, { reason: '' }); form.defaults({ ...props.settings, reason: '' }); }, onError: () => toast.error('Template belum dapat disimpan. Periksa data.') });
}
function reload() { router.reload({ onSuccess: () => { Object.assign(form, props.settings, { reason: '' }); form.defaults({ ...props.settings, reason: '' }); form.clearErrors(); } }); }
</script>
<template>
    <Head title="Template Nota" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div><h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Template Nota</h1><p class="mt-1 text-sm text-muted-foreground">Atur tampilan nota penyewaan yang dicetak oleh kasir.</p></div>
            <Button type="button" variant="outline" @click="historyOpen = true"><History class="size-4" /> Riwayat ({{ histories.total }})</Button>
        </header>

        <div class="grid min-w-0 items-start gap-5 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)]">
            <form class="min-w-0 space-y-4" @submit.prevent="submit">
                <section class="space-y-4 rounded-xl border bg-card p-4 sm:p-5">
                    <h2 class="font-semibold">Identitas usaha</h2>
                    <div class="flex items-center gap-3">
                        <img src="/images/kesya-logo.png" alt="Logo Sanggar Kesya" class="size-16 shrink-0 rounded-lg border bg-white object-contain p-1" />
                        <div class="min-w-0 flex-1 space-y-1.5"><Label for="store-name" required>Nama usaha</Label><Input id="store-name" v-model="form.store_name" required maxlength="100" /><InputError :message="form.errors.store_name" /></div>
                    </div>
                    <div class="space-y-1.5"><Label for="store-address">Alamat usaha</Label><textarea id="store-address" v-model="form.store_address" rows="2" maxlength="250" class="w-full rounded-md border bg-background p-2.5 text-sm" /><InputError :message="form.errors.store_address" /></div>
                    <div class="space-y-1.5"><Label for="store-phone">Nomor kontak</Label><Input id="store-phone" v-model="form.store_phone" maxlength="50" /><InputError :message="form.errors.store_phone" /></div>
                </section>

                <section class="space-y-4 rounded-xl border bg-card p-4 sm:p-5">
                    <h2 class="font-semibold">Tampilan struk</h2>
                    <fieldset class="grid grid-cols-2 gap-2">
                        <legend class="sr-only">Format nota</legend>
                        <label v-for="option in [{value: 'visual', title: 'Struk visual', icon: ReceiptText}, {value: 'text', title: 'Teks kustom', icon: Type}]" :key="option.value" class="relative flex cursor-pointer items-center gap-2 rounded-lg border p-3 text-sm font-medium transition-colors focus-within:ring-2 focus-within:ring-ring" :class="form.layout_mode === option.value ? 'border-primary bg-accent text-accent-foreground' : 'hover:bg-muted/40'">
                            <input v-model="form.layout_mode" type="radio" name="layout" :value="option.value" class="size-4 shrink-0 accent-primary" /><component :is="option.icon" class="hidden size-4 sm:block" aria-hidden="true" />{{ option.title }}
                        </label>
                    </fieldset>
                    <InputError :message="form.errors.layout_mode" />
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5"><Label required>Lebar kertas</Label><div role="group" aria-label="Lebar kertas" class="grid grid-cols-2 gap-1 rounded-lg border p-1"><button v-for="width in [58,80]" :key="width" type="button" class="rounded-md px-2 py-2 text-sm font-medium" :class="form.paper_width === width ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'" :aria-pressed="form.paper_width === width" @click="form.paper_width = width">{{ width }} mm</button></div><InputError :message="form.errors.paper_width" /></div>
                        <div class="space-y-1.5"><Label for="font" required>Ukuran font</Label><Input id="font" v-model.number="form.font_size" type="number" min="9" max="14" step="1" required class="h-11" /><InputError :message="form.errors.font_size" /></div>
                    </div>
                    <div v-if="form.layout_mode === 'text'" class="space-y-3">
                        <div class="space-y-1.5"><Label for="alignment" required>Perataan teks</Label><select id="alignment" v-model="form.alignment" required class="w-full rounded-md border bg-background p-2.5 text-sm"><option value="left">Kiri</option><option value="center">Tengah</option></select><InputError :message="form.errors.alignment" /></div>
                        <div class="space-y-1.5"><Label for="body" required>Isi template kustom</Label><p class="text-xs text-muted-foreground">Variabel diisi otomatis. Yang bertanda * wajib ada.</p><textarea id="body" ref="bodyInput" v-model="form.body" rows="12" maxlength="4000" required class="w-full rounded-md border bg-background p-2 font-mono text-xs" /><InputError :message="form.errors.body" /></div>
                        <details class="rounded-md border p-3"><summary class="cursor-pointer text-sm font-medium">Masukkan variabel nota</summary><div class="mt-3 flex flex-wrap gap-1"><Button v-for="key in variables" :key="key" size="sm" variant="outline" type="button" @click="insert(key)">{{ token(key) }}<span v-if="requiredVariables.includes(key)" class="text-red-600">*</span></Button></div></details>
                        <Button variant="outline" size="sm" type="button" @click="form.body = defaults.body">Gunakan teks bawaan</Button>
                    </div>
                    <p v-else-if="form.errors.body" class="text-sm text-destructive">{{ form.errors.body }} Periksa format teks kustom.</p>
                    <div class="space-y-1.5"><Label for="footer">Teks penutup</Label><textarea id="footer" v-model="form.footer" rows="2" maxlength="500" class="w-full rounded-md border bg-background p-2.5 text-sm" /><InputError :message="form.errors.footer" /></div>
                </section>
                <section class="space-y-3 rounded-xl border bg-card p-4 sm:p-5">
                    <details class="group"><summary class="flex cursor-pointer list-none items-center justify-between text-sm font-medium">Catatan perubahan (opsional)<ChevronDown class="size-4 text-muted-foreground group-open:rotate-180" /></summary><textarea v-model="form.reason" aria-label="Catatan perubahan" placeholder="Tambahkan jika diperlukan" rows="2" maxlength="500" class="mt-3 w-full rounded-md border bg-background p-2.5 text-sm" /></details>
                    <InputError :message="form.errors.reason" /><InputError :message="form.errors.revision" />
                    <Button v-if="form.errors.revision" type="button" variant="outline" @click="reload">Muat ulang pengaturan</Button>
                    <div class="flex flex-wrap justify-end gap-2 border-t pt-3"><Button type="button" variant="outline" :disabled="form.processing" @click="confirmReset = true"><RotateCcw class="size-4" /> Reset tampilan</Button><Button type="submit" :disabled="form.processing || !form.isDirty"><Save class="size-4" />{{ form.processing ? 'Menyimpan…' : 'Simpan template' }}</Button></div>
                </section>
            </form>
            <section class="min-w-0 overflow-hidden rounded-xl border bg-card lg:sticky lg:top-20">
                <header class="flex flex-wrap items-center justify-between gap-2 border-b p-4 sm:p-5"><div><h2 class="font-semibold">Pratinjau nota</h2><p class="text-xs text-muted-foreground">Data contoh · {{ form.paper_width }} mm</p></div><span v-if="form.isDirty" class="text-xs text-primary">Belum disimpan</span><span v-else class="text-xs text-muted-foreground">Versi {{ settings.revision }}</span></header>
                <div class="bg-muted/50 p-4 sm:p-6"><ScrollRegion label="Pratinjau nota" viewport-class="max-h-[min(68dvh,40rem)] py-1"><ReceiptPreview :settings="form" :visual="sampleVisual" :text="preview" /></ScrollRegion></div>
                <p class="border-t px-4 py-3 text-xs text-muted-foreground">Logo dan format visual tersedia saat cetak sistem / PDF. BLE tetap mencetak versi teks.</p>
            </section>
        </div>
    </main>
    <Dialog v-model:open="historyOpen"><DialogContent class="flex max-h-[90dvh] flex-col overflow-hidden sm:max-w-2xl">
        <DialogHeader><DialogTitle>Riwayat template ({{ histories.total }})</DialogTitle><DialogDescription>Perubahan pengaturan yang sudah disimpan.</DialogDescription></DialogHeader>
        <ScrollRegion label="Riwayat perubahan" :reset-key="histories.current_page + ':' + histories.per_page" viewport-class="max-h-[min(60dvh,30rem)]"><div class="space-y-2">
            <article v-for="entry in histories.data" :key="entry.id" class="space-y-2 rounded-lg border p-3 text-sm">
                <p class="font-semibold">Versi {{ entry.after.revision }} · {{ entry.actor_snapshot?.name ?? 'Sistem' }}</p><p class="text-xs text-muted-foreground">{{ new Date(entry.created_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' }) }} WIB</p><p v-if="entry.reason" class="whitespace-pre-wrap break-words">{{ entry.reason }}</p>
                <details><summary class="cursor-pointer text-xs font-medium">Lihat data sebelum / sesudah</summary><div class="mt-2 grid gap-2 sm:grid-cols-2"><div v-for="part in [{label:'Sebelum', data:entry.before}, {label:'Sesudah', data:entry.after}]" :key="part.label" class="min-w-0"><p class="font-medium">{{ part.label }}</p><pre class="whitespace-pre-wrap break-all text-xs">{{ part.data ? JSON.stringify(part.data, null, 2) : '—' }}</pre></div></div></details>
            </article>
        </div></ScrollRegion><PageControls :page="histories" label="riwayat" />
    </DialogContent></Dialog>
    <Dialog v-model:open="confirmReset"><DialogContent class="sm:max-w-sm"><DialogHeader><DialogTitle>Reset tampilan nota?</DialogTitle><DialogDescription>Nama usaha, kontak, teks penutup dan template kustom tidak berubah. Tekan Simpan template untuk menerapkan perubahan.</DialogDescription></DialogHeader><div class="flex justify-end gap-2"><Button variant="outline" @click="confirmReset = false">Batal</Button><Button @click="restoreDefaults">Reset tampilan</Button></div></DialogContent></Dialog>
</template>
