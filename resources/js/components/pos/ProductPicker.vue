<script setup lang="ts">
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import PageControls from '@/components/shared/PageControls.vue';
import { POS_PAGE_SIZES } from '@/lib/pagination';
import { Search, Plus, Shirt } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePosSearch } from '@/composables/usePosSearch';
import ProductThumbnail from '@/components/pos/ProductThumbnail.vue';
import { effectiveDailyRate, rupiah, type Product } from '@/lib/rentalPos';
import { index } from '@/routes/pos/products';

defineProps<{ disabled: boolean; terminal?: boolean; dailyPricing?: boolean; defaultRate: number | null }>();
function price(p: Product, rate: number | null, daily = false) { const value = effectiveDailyRate(p, rate); return value === null ? 'Tarif belum diatur' : rupiah(value) + (daily ? '/hari' : '/barang'); }
const emit = defineEmits<{ add: [product: Product, trigger: HTMLElement] }>();
const { search, results, loading, error, load, meta, go } = usePosSearch<Product>(index().url);
defineExpose({ refresh: load });
</script>

<template>
    <section :class="terminal ? 'pos-product-picker' : 'kesya-panel space-y-3 p-4'">
        <h2 v-if="!terminal" class="font-semibold">Pilih jenis barang</h2>
        <div class="relative shrink-0">
            <Search class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-muted-foreground" />
            <Input v-model="search" class="h-12 pl-12 text-base" aria-label="Cari jenis barang" placeholder="Cari jenis barang…" maxlength="160" :disabled="disabled" />
        </div>
        <ScrollRegion label="Katalog barang" :class="terminal ? 'flex-1' : ''"
            :viewport-class="terminal ? 'flex-1 min-h-0 p-0.5' : 'max-h-[min(30dvh,18rem)]'"
            :reset-key="meta.current_page + ':' + meta.per_page + ':' + search">
            <p v-if="loading" role="status" class="py-6 text-sm text-muted-foreground">Memuat barang…</p>
            <div v-else-if="error" role="alert" class="space-y-3 py-4 text-sm"><p>{{ error }}</p><Button type="button" variant="outline" @click="load">Coba lagi</Button></div>
            <div v-else-if="!results.length" class="grid min-h-40 place-content-center text-center text-muted-foreground">
                <Shirt class="mx-auto mb-3 size-8" /><p class="text-sm">{{ search ? 'Jenis barang tidak ditemukan.' : 'Belum ada jenis barang aktif.' }}</p>
            </div>
            <div v-else-if="terminal" class="pos-product-grid">
                <button v-for="product in results" :key="product.ulid" type="button"
                    :disabled="disabled" :aria-label="'Tambah ' + product.name"
                    class="pos-product-tile" @click="emit('add', product, $event.currentTarget as HTMLElement)">
                    <ProductThumbnail :src="product.image_url" class="pos-product-media" />
                    <span class="min-w-0 max-w-full break-words text-left leading-snug"><span class="block text-sm font-semibold sm:text-base">{{ product.name }}</span><span class="mt-1 block text-xs font-medium text-muted-foreground">{{ price(product, defaultRate, dailyPricing) }}</span></span>
                    <span class="ml-auto grid size-8 shrink-0 place-items-center rounded-full bg-accent text-accent-foreground"><Plus class="size-[18px]" /></span>
                </button>
            </div>
            <div v-else class="divide-y rounded-lg border">
                <article v-for="product in results" :key="product.ulid" class="flex min-w-0 items-center gap-3 p-3 hover:bg-muted/50">
                    <ProductThumbnail :src="product.image_url" class="size-11" />
                    <div class="min-w-0 flex-1"><h3 class="break-words text-sm font-medium">{{ product.name }}</h3><p class="text-xs text-muted-foreground">{{ price(product, defaultRate, dailyPricing) }}</p></div>
                    <Button type="button" variant="outline" size="sm" :disabled="disabled" class="shrink-0" @click="emit('add', product, $event.currentTarget as HTMLElement)"><Plus class="size-4" /> Tambah</Button>
                </article>
            </div>
        </ScrollRegion>
        <PageControls v-if="!error" :page="meta" label="barang" :sizes="POS_PAGE_SIZES" :disabled="loading || disabled" local compact @change="go" />
    </section>
</template>
