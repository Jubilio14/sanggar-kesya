<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Building2, Pencil, Plus, Search, RotateCcw } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import PageControls from '@/components/shared/PageControls.vue';
import { useAutoFilter } from '@/composables/useAutoFilter';
import { posApi, errorText, PosApiError } from '@/lib/posApi';
import type { Institution, InstitutionGroup } from '@/lib/rentalPos';
import type { Pagination } from '@/lib/rentalManagement';
defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: '/admin' }, { title: 'Master Instansi', href: '/admin/institutions' }] } });
const props = defineProps<{ rows: Pagination<Institution>; filters: { search: string } }>();
const filters = ref({ ...props.filters });
const stopFilter = useAutoFilter('/admin/institutions', filters);
const open = ref(false), root = ref<Institution | null>(null), target = ref<InstitutionGroup | null>(null), groupMode = ref(false);
const name = ref(''), active = ref(true), processing = ref(false), message = ref('');
function show(institution: Institution | null, item: InstitutionGroup | null = null, group = false) {
    stopFilter(); root.value = institution; target.value = item; groupMode.value = group;
    name.value = item?.name ?? ''; active.value = item?.is_active ?? true; message.value = ''; open.value = true;
}
async function save() {
    if (processing.value || !name.value.trim()) return;
    processing.value = true; message.value = '';
    const path = groupMode.value ? (target.value ? '/admin/institutions/' + root.value!.ulid + '/groups/' + target.value.ulid : '/pos/institutions/' + root.value!.ulid + '/groups') : (target.value ? '/admin/institutions/' + target.value.ulid : '/pos/institutions');
    try {
        await posApi(path, { name: name.value.trim(), ...(target.value ? { is_active: active.value } : {}) });
        open.value = false; toast.success(groupMode.value ? 'Data unit disimpan.' : 'Data instansi disimpan.'); router.reload({ only: ['rows'] });
    } catch (e) {
        message.value = e instanceof PosApiError ? Object.values(e.errors).flat().join(' ') || errorText(e) : errorText(e);
    } finally { processing.value = false; }
}
function go(page: number, size: number) { router.get('/admin/institutions', { ...filters.value, page, per_page: size }, { preserveState: true, preserveScroll: true }); }
</script>
<template>
    <Head title="Master Instansi" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-semibold tracking-tight">Master Instansi</h1><p class="mt-1 text-sm text-muted-foreground">Kelola instansi beserta unit atau bagiannya.</p></div><Button @click="show(null)"><Plus class="size-4" /> Tambah instansi</Button></header>
        <div class="kesya-filter-bar flex items-center gap-2"><div class="relative min-w-0 flex-1"><Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><Input v-model="filters.search" class="pl-9" placeholder="Cari instansi atau unit…" maxlength="160" /></div><Button variant="outline" :disabled="!filters.search" @click="filters.search = ''"><RotateCcw class="size-4" /> Reset</Button></div>
        <section class="divide-y overflow-hidden rounded-xl border bg-card">
            <p v-if="!rows.data.length" class="p-8 text-center text-sm text-muted-foreground">Belum ada instansi yang sesuai.</p>
            <article v-for="i in rows.data" :key="i.ulid" class="space-y-3 p-4">
                <div class="flex flex-wrap items-center gap-3"><span class="kesya-icon-tile"><Building2 class="size-5" /></span><div class="min-w-0 flex-1"><h2 class="break-words font-semibold">{{ i.name }}</h2><p class="text-xs text-muted-foreground">{{ i.groups.length }} unit / bagian · {{ i.is_active ? 'Aktif' : 'Nonaktif' }}</p></div><Button variant="outline" size="sm" @click="show(i, i)"><Pencil class="size-4" /> Edit</Button><Button variant="outline" size="sm" :disabled="!i.is_active" @click="show(i, null, true)"><Plus class="size-4" /> Tambah unit</Button></div>
                <div v-if="i.groups.length" class="ml-3 divide-y rounded-lg border sm:ml-12">
                    <div v-for="g in i.groups" :key="g.ulid" class="flex items-center gap-3 p-3"><span class="min-w-0 flex-1 break-words text-sm">{{ g.name }}</span><span class="text-xs text-muted-foreground">{{ g.is_active ? 'Aktif' : 'Nonaktif' }}</span><Button variant="ghost" size="sm" @click="show(i, g, true)"><Pencil class="size-4" /> Edit</Button></div>
                </div>
            </article>
        </section>
        <PageControls :page="rows" label="instansi" local @change="go" />
        <Dialog v-model:open="open"><DialogContent :show-close-button="!processing"><DialogHeader><DialogTitle>{{ target ? 'Edit' : 'Tambah' }} {{ groupMode ? 'unit / bagian' : 'instansi' }}</DialogTitle><DialogDescription>{{ groupMode ? root?.name : 'Data dapat dipilih dari kasir dan pelanggan.' }}</DialogDescription></DialogHeader><form class="space-y-4" @submit.prevent="save"><div class="space-y-2"><Label required for="institution-name">{{ groupMode ? 'Nama unit / bagian' : 'Nama instansi' }}</Label><Input id="institution-name" v-model="name" :placeholder="groupMode ? 'Contoh: 10B, Divisi Umum' : 'Contoh: SMA 2, Bank BRI'" required maxlength="160" :disabled="processing" /></div><label v-if="target" class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="active" :disabled="processing" class="accent-primary" /> Aktif</label><p v-if="message" role="alert" class="text-sm text-destructive">{{ message }}</p><DialogFooter><Button type="button" variant="outline" :disabled="processing" @click="open = false">Batal</Button><Button type="submit" :disabled="processing || !name.trim()">Simpan</Button></DialogFooter></form></DialogContent></Dialog>
    </main>
</template>
