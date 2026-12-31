<script setup lang="ts">
import StickyFilter from '@/components/shared/StickyFilter.vue';
import type { PageMeta } from "@/lib/pagination";
import { statusOptions } from "@/lib/pagination";
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import FilterSelect from "@/components/shared/FilterSelect.vue";
import PageControls from "@/components/shared/PageControls.vue";
import { Head, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onScopeDispose, ref, watch } from 'vue';
import { LayoutGrid, List, Plus, Search, Shirt, RotateCcw, Settings2 } from '@lucide/vue';
import CatalogItemActions from '@/components/catalog/CatalogItemActions.vue';
import { readCatalogView, saveCatalogView, type CatalogViewMode } from '@/lib/catalogView';
import ProductThumbnail from '@/components/pos/ProductThumbnail.vue';
import { effectiveDailyRate, rupiah, type Product as PosProduct } from '@/lib/rentalPos';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogFooter } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { useAutoFilter } from '@/composables/useAutoFilter';
import { dashboard } from '@/routes/admin';
import { index } from '@/routes/admin/catalog';
import { update as updateDailyRate } from '@/routes/admin/rental-settings';
import * as productsRoutes from '@/routes/admin/products';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Master Barang', href: index() }] } });
type Product = PosProduct & { is_active: boolean };
type Filters = { search: string; status: string };
const props = defineProps<{ rows: PageMeta & { data: Product[]; total: number; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null }; filters: Filters; default_daily_rate: number | null; default_daily_rate_revision: number }>();
const filters = ref({ ...props.filters });
const viewMode = ref<CatalogViewMode>('grid');
onMounted(() => { viewMode.value = readCatalogView(); });
function setViewMode(value: CatalogViewMode) {
    viewMode.value = value;
    saveCatalogView(value);
}
const scrollKey = computed(() => [
    viewMode.value, props.rows.current_page, props.rows.per_page,
    props.filters.search, props.filters.status, props.rows.data[0]?.ulid,
].join(':'));
const hasFilters = computed(() => Boolean(filters.value.search || filters.value.status));
const stopFilter = useAutoFilter(index().url, filters);
const filtersPending = computed(() => filters.value.search.trim() !== props.filters.search || filters.value.status !== props.filters.status);
const rateOpen = ref(false);
const rateForm = useForm({ daily_rate: '' as number | string, revision: props.default_daily_rate_revision });
const minDefaultRate = 1000;
const defaultRateStep = 1000;
const maxDefaultRate = 1000000000;
const validRate = computed(() => {
    const amount = Number(rateForm.daily_rate);
    return Number.isSafeInteger(amount) && amount >= minDefaultRate && amount <= maxDefaultRate && amount % defaultRateStep === 0;
});
let rateTrigger: HTMLElement | null = null;
function openRate(event: MouseEvent) {
    if (filtersPending.value) return;
    rateTrigger = event.currentTarget as HTMLElement;
    stopFilter();
    rateForm.clearErrors();
    rateForm.daily_rate = props.default_daily_rate ?? '';
    rateForm.revision = props.default_daily_rate_revision;
    rateOpen.value = true;
}
function restoreRateFocus(event: Event) {
    if (rateTrigger?.isConnected) {
        event.preventDefault();
        rateTrigger.focus();
    }
    rateTrigger = null;
}
function saveRate() {
    if (!validRate.value || rateForm.processing || rateForm.errors.revision) return;
    rateForm.patch(updateDailyRate({ query: {
        ...props.filters, page: props.rows.current_page, per_page: props.rows.per_page,
    } }).url, {
        preserveScroll: true,
        onSuccess: () => { rateOpen.value = false; },
        onError: () => toast.error('Harga default belum tersimpan.'),
    });
}
const open = ref(false);
const target = ref<Product | null>(null);
const addButton = ref<HTMLButtonElement | null>(null);
let returnFocus: HTMLElement | null = null;
const form = useForm({ name: '', is_active: true, daily_rate_override: '' as string | number, image: null as File | null, remove_image: false });
const mode = ref<'default' | 'custom'>('default');
const preview = ref<string | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);
const shownImage = computed(() => preview.value || (form.remove_image ? null : target.value?.image_url));
function clearPreview() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = null;
    form.image = null;
    if (fileInput.value) fileInput.value.value = '';
}
function selectImage(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    clearPreview();
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 3072 * 1024) {
        form.setError('image', 'Pilih JPG, PNG, atau WebP maksimal 3 MB.');
        return;
    }
    form.clearErrors('image');
    form.remove_image = false;
    form.image = file;
    preview.value = URL.createObjectURL(file);
}
watch(open, value => { if (!value) clearPreview(); });
onScopeDispose(clearPreview);
function rateText(item: Product) {
    const rate = effectiveDailyRate(item, props.default_daily_rate);
    return rate === null ? 'Belum diatur' : rupiah(rate) + ' /hari';
}
function openForm(item: Product | null = null, trigger: HTMLElement | null = null) {
    stopFilter();
    returnFocus = trigger ?? addButton.value;
    target.value = item;
    clearPreview();
    form.reset();
    mode.value = item?.daily_rate_override == null ? 'default' : 'custom';
    form.clearErrors();
    if (item) Object.assign(form, { name: item.name, is_active: item.is_active, daily_rate_override: item.daily_rate_override ?? '' });
    open.value = true;
}
function restoreFocus(event: Event) {
    const button = returnFocus?.isConnected ? returnFocus : addButton.value;
    if (button?.isConnected) {
        event.preventDefault();
        button.focus();
    }
    returnFocus = null;
}
function submit() {
    if (form.processing) return;
    const amount = Number(form.daily_rate_override);
    if (mode.value === 'custom' && (!Number.isSafeInteger(amount) || amount < 1 || amount > 1000000000)) {
        form.setError('daily_rate_override', 'Isi tarif khusus antara Rp1 dan Rp1.000.000.000.');
        return;
    }
    const options = { preserveScroll: true, forceFormData: true, onSuccess: () => { open.value = false; filters.value = { ...props.filters }; }, onError: () => toast.error('Periksa pesan validasi.') };
    form.transform(data => ({
        ...data,
        daily_rate_override: mode.value === 'default' ? null : amount,
        ...(target.value ? { _method: 'PATCH' } : {}),
    })).post(target.value ? productsRoutes.update({ product: target.value.ulid }).url : productsRoutes.store().url, options);
}
</script>

<template>
    <Head title="Master Barang" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6 @container">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Master Barang</h1>
                <p class="mt-1 text-sm text-muted-foreground">Kelola jenis barang dan tarif sewa yang tersedia di kasir.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button type="button" variant="outline" class="h-10 gap-2" :disabled="filtersPending" @click="openRate">
                    <Settings2 class="size-4" aria-hidden="true" /> Atur harga default
                </Button>
                <button ref="addButton" type="button" class="inline-flex h-10 cursor-pointer items-center justify-center gap-2 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground outline-none transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2" @click="openForm()">
                    <Plus class="size-4" aria-hidden="true" /> Tambah barang
                </button>
            </div>
        </header>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border bg-card px-4 py-3 text-sm">
            <span class="text-muted-foreground">Harga default</span>
            <strong class="font-semibold tabular-nums">{{ default_daily_rate === null ? 'Belum diatur' : rupiah(default_daily_rate) }}</strong>
            <span v-if="default_daily_rate !== null" class="text-xs text-muted-foreground">/ barang / hari</span>
        </div>

        <StickyFilter>
        <div class="kesya-filter-bar">
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-0 flex-[1_1_14rem] space-y-1">
                    <Label for="catalog-search">Cari nama</Label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <Input id="catalog-search" v-model="filters.search" maxlength="100" placeholder="Cari jenis barang…" class="pl-9" />
                    </div>
                </div>
                <div class="min-w-0 flex-[1_1_9rem] space-y-1 @min-[38rem]:max-w-48">
                    <Label for="catalog-status">Status</Label>
                    <FilterSelect id="catalog-status" label="Status" v-model="filters.status" :options="statusOptions" />
                </div>
                <Button type="button" variant="outline" :disabled="!hasFilters" @click="filters = { search: '', status: '' }">
                    <RotateCcw class="size-4" aria-hidden="true" /> Reset
                </Button>
                <div class="flex shrink-0 items-center gap-0.5 rounded-md border bg-muted/60 p-0.5 @min-[38rem]:ml-auto" role="group" aria-label="Tampilan barang">
                    <Button type="button" variant="ghost" size="sm" class="h-[2.125rem] px-2.5"
                        :class="viewMode === 'grid' ? 'bg-card text-primary shadow-xs hover:bg-card' : 'text-muted-foreground'"
                        :aria-pressed="viewMode === 'grid'" @click="setViewMode('grid')">
                        <LayoutGrid class="size-4" aria-hidden="true" /> Grid
                    </Button>
                    <Button type="button" variant="ghost" size="sm" class="h-[2.125rem] px-2.5"
                        :class="viewMode === 'list' ? 'bg-card text-primary shadow-xs hover:bg-card' : 'text-muted-foreground'"
                        :aria-pressed="viewMode === 'list'" @click="setViewMode('list')">
                        <List class="size-4" aria-hidden="true" /> List
                    </Button>
                </div>
            </div>
        </div>
        </StickyFilter>

        <ScrollRegion label="Daftar barang" :reset-key="scrollKey" viewport-class="max-h-[min(62dvh,42rem)]" class="min-w-0">
            <div v-if="!rows.data.length" class="flex flex-col items-center justify-center gap-3 rounded-lg border bg-card px-4 py-12 text-center">
                <div class="grid size-14 place-items-center rounded-lg bg-accent/60 text-primary">
                    <Shirt class="size-7" aria-hidden="true" />
                </div>
                <div>
                    <p class="font-medium">{{ rows.total > 0 ? 'Tidak ada barang pada halaman ini' : hasFilters ? 'Tidak ada barang yang cocok' : 'Belum ada barang' }}</p>
                    <p class="mt-1 text-sm text-muted-foreground">{{ rows.total > 0 ? 'Gunakan navigasi halaman untuk melihat barang.' : hasFilters ? 'Coba kata kunci atau status lain.' : 'Tambahkan jenis barang untuk digunakan di kasir.' }}</p>
                </div>
                <Button v-if="hasFilters" type="button" variant="outline" @click="filters = { search: '', status: '' }">Reset filter</Button>
                <Button v-else-if="rows.total === 0" type="button" variant="outline" @click="openForm()"><Plus aria-hidden="true" /> Tambah barang</Button>
            </div>

            <section v-else-if="viewMode === 'grid'" aria-label="Galeri barang"
                class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,9rem),1fr))] gap-3 p-0.5 @min-[34rem]:grid-cols-[repeat(auto-fill,minmax(min(100%,12rem),1fr))] @min-[56rem]:grid-cols-[repeat(auto-fill,minmax(min(100%,14rem),1fr))] @min-[56rem]:gap-4">
                <article v-for="item in rows.data" :key="item.ulid"
                    class="flex min-w-0 flex-col rounded-xl border bg-card p-2 transition-colors hover:border-primary/40">
                    <ProductThumbnail :src="item.image_url" class="aspect-[4/3] w-full rounded-lg" />
                    <div class="flex flex-1 flex-col gap-2 px-1.5 pt-2 pb-1.5 sm:px-2">
                        <div class="flex items-start justify-between gap-1">
                            <h2 class="min-w-0 pt-2 text-sm font-semibold leading-snug [overflow-wrap:anywhere] sm:text-base">{{ item.name }}</h2>
                            <CatalogItemActions :product="item" @edit="trigger => openForm(item, trigger)" />
                        </div>
                        <div class="mt-auto min-w-0">
                            <p class="font-semibold leading-snug tabular-nums [overflow-wrap:anywhere]">{{ rateText(item) }}</p>
                            <p class="mt-0.5 text-xs text-muted-foreground">{{ item.daily_rate_override === null ? 'Tarif default' : 'Tarif khusus' }}</p>
                        </div>
                        <div class="mt-1 flex items-center gap-1.5 border-t pt-2 text-xs font-medium"
                            :class="item.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'">
                            <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />
                            {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                        </div>
                    </div>
                </article>
            </section>

            <section v-else aria-label="List barang" class="rounded-lg border bg-card">
                <div class="sticky top-0 z-[2] hidden grid-cols-[minmax(0,1fr)_minmax(7rem,10rem)_5rem_2.5rem] gap-3 rounded-t-lg border-b bg-muted px-3 py-3 text-xs font-medium text-muted-foreground @min-[36rem]:grid">
                    <span>Nama jenis barang</span><span>Tarif sewa</span><span>Status</span><span class="text-center">Aksi</span>
                </div>
                <article v-for="item in rows.data" :key="item.ulid"
                    class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-3 border-b px-3 py-2.5 last:border-0 hover:bg-muted/30 @min-[36rem]:grid-cols-[minmax(0,1fr)_minmax(7rem,10rem)_5rem_2.5rem]">
                    <div class="flex min-w-0 items-center gap-3">
                        <ProductThumbnail :src="item.image_url" class="size-14 rounded-lg" />
                        <div class="min-w-0 space-y-1">
                            <h2 class="text-sm font-semibold [overflow-wrap:anywhere]">{{ item.name }}</h2>
                            <div class="space-y-1 @min-[36rem]:hidden">
                                <p class="text-xs font-medium tabular-nums [overflow-wrap:anywhere]">{{ rateText(item) }}</p>
                                <p class="text-xs text-muted-foreground">{{ item.daily_rate_override === null ? 'Tarif default' : 'Tarif khusus' }}</p>
                                <p class="flex items-center gap-1.5 text-xs font-medium" :class="item.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'">
                                    <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />{{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="hidden min-w-0 text-sm @min-[36rem]:block">
                        <p class="font-medium tabular-nums [overflow-wrap:anywhere]">{{ rateText(item) }}</p>
                        <p class="text-xs text-muted-foreground">{{ item.daily_rate_override === null ? 'Tarif default' : 'Tarif khusus' }}</p>
                    </div>
                    <div class="hidden items-center gap-1.5 text-xs font-medium @min-[36rem]:flex" :class="item.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'">
                        <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />{{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                    </div>
                    <CatalogItemActions :product="item" @edit="trigger => openForm(item, trigger)" />
                </article>
            </section>
        </ScrollRegion>
        <PageControls :page="rows" label="barang" :disabled="filters.search.trim() !== props.filters.search || filters.status !== props.filters.status" />
    </main>
    <Dialog :open="rateOpen" @update:open="value => { if (!rateForm.processing) rateOpen = value }">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-md" :show-close-button="!rateForm.processing" @close-auto-focus="restoreRateFocus">
            <DialogHeader>
                <DialogTitle>Atur harga default</DialogTitle>
                <DialogDescription>Berlaku untuk semua barang yang tidak memiliki harga khusus, pada transaksi baru.</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="saveRate">
                <div class="space-y-2">
                    <Label for="default-rate" required>Harga per barang per hari</Label>
                    <div class="relative">
                        <span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground">Rp</span>
                        <Input id="default-rate" v-model="rateForm.daily_rate" type="number" :min="minDefaultRate" :max="maxDefaultRate" :step="defaultRateStep" aria-describedby="default-rate-help" required class="pl-10" :disabled="rateForm.processing" />
                    </div>
                    <p id="default-rate-help" class="text-xs text-muted-foreground">Minimal Rp1.000, kelipatan Rp1.000.</p>
                    <InputError :message="rateForm.errors.daily_rate" />
                </div>
                <div v-if="validRate" class="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted px-3 py-3 text-sm">
                    <span class="text-muted-foreground">Contoh: 2 barang × 2 hari</span>
                    <span class="font-semibold tabular-nums">{{ rupiah(Number(rateForm.daily_rate) * 4) }}</span>
                </div>
                <InputError :message="rateForm.errors.revision" />
                <p v-if="rateForm.errors.revision" class="text-xs text-muted-foreground">Tutup dialog dan buka kembali untuk menggunakan pengaturan terbaru.</p>
                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="rateForm.processing" @click="rateOpen = false">Batal</Button>
                    <Button type="submit" :disabled="rateForm.processing || !validRate || !!rateForm.errors.revision || Number(rateForm.daily_rate) === default_daily_rate">Simpan harga</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
    <Dialog :open="open" @update:open="value => { if (!form.processing) open = value }">
        <DialogContent class="max-h-[90dvh] overflow-y-auto" :show-close-button="!form.processing" @close-auto-focus="restoreFocus">
            <DialogHeader><DialogTitle>{{ target ? 'Edit jenis barang' : 'Tambah jenis barang' }}</DialogTitle><DialogDescription>Jenis yang aktif dapat dipilih saat transaksi baru. Nota dan riwayat lama tetap disimpan.</DialogDescription></DialogHeader>
            <form class="space-y-4" @submit.prevent="submit">
                <div class="space-y-2"><Label for="product-name" required>Nama jenis barang</Label><Input id="product-name" v-model="form.name" required maxlength="160" :disabled="form.processing" /><InputError :message="form.errors.name" /></div>
                <div class="space-y-2">
                    <Label for="price-mode" required>Tarif sewa harian</Label>
                    <select id="price-mode" v-model="mode" :disabled="form.processing" class="h-10 w-full rounded-md border bg-background px-3 text-sm" @change="form.clearErrors('daily_rate_override')">
                        <option value="default">Tarif default{{ default_daily_rate === null ? ' (belum diatur)' : ' — ' + rupiah(default_daily_rate) + '/hari' }}</option>
                        <option value="custom">Tarif khusus barang</option>
                    </select>
                    <div v-if="mode === 'custom'" class="space-y-1"><Label for="product-price" required>Nominal (Rp per unit/hari)</Label><Input id="product-price" v-model="form.daily_rate_override" type="number" min="1" max="1000000000" step="1" required :disabled="form.processing" /></div>
                    <InputError :message="form.errors.daily_rate_override" />
                </div>
                <div class="space-y-2">
                    <Label for="product-image">Foto barang (opsional)</Label>
                    <div class="flex items-center gap-3">
                        <ProductThumbnail :src="shownImage" class="size-20" />
                        <div class="min-w-0 flex-1 space-y-2">
                            <input id="product-image" ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" :disabled="form.processing" class="block w-full text-xs file:mr-2 file:rounded-md file:border file:bg-card file:px-2 file:py-2" @change="selectImage" />
                            <p v-if="form.image" class="truncate text-xs">{{ form.image.name }}</p>
                            <p class="text-xs text-muted-foreground">JPG, PNG, WebP · maks. 3 MB dan 4000 × 4000 px. Tanpa foto akan tampil ikon.</p>
                            <Button v-if="form.image" type="button" variant="outline" size="sm" :disabled="form.processing" @click="clearPreview">Batalkan foto baru</Button>
                            <Button v-else-if="target?.image_url && !form.remove_image" type="button" variant="outline" size="sm" :disabled="form.processing" @click="form.remove_image = true">Hapus foto</Button>
                            <Button v-else-if="form.remove_image" type="button" variant="outline" size="sm" :disabled="form.processing" @click="form.remove_image = false">Pulihkan foto</Button>
                        </div>
                    </div>
                    <InputError :message="form.errors.image || form.errors.remove_image" />
                </div>
                <label class="flex cursor-pointer items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" :disabled="form.processing" /> Aktif di kasir</label><InputError :message="form.errors.is_active" />
                <DialogFooter><Button type="button" variant="outline" :disabled="form.processing" @click="open = false">Batal</Button><Button type="submit" :disabled="form.processing">Simpan</Button></DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
