<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePosSearch } from '@/composables/usePosSearch';
import { rupiah, type Product, type CartLine } from '@/lib/rentalPos';
import { index } from '@/routes/pos/products';
const props = defineProps<{ cart: CartLine[]; disabled: boolean }>();
const emit = defineEmits<{ add: [product: Product] }>();
const { search, results, loading, error, load } = usePosSearch<Product>(index().url);
const remaining = (product: Product) => product.available_quantity - (props.cart.find((line) => line.ulid === product.ulid)?.quantity ?? 0);
defineExpose({ refresh: load });
</script>
<template>
    <section class="min-w-0 space-y-3 rounded-lg border p-4">
        <h2 class="font-semibold">Pilih barang</h2>
        <Input v-model="search" aria-label="Cari barang" placeholder="Cari nama barang…" maxlength="160" :disabled="disabled" />
        <p v-if="loading" role="status" class="text-sm text-muted-foreground">Memuat barang…</p>
        <div v-else-if="error" role="alert" class="space-y-2 text-sm"><p>{{ error }}</p><Button type="button" variant="outline" size="sm" @click="load">Coba lagi</Button></div>
        <p v-else-if="!results.length" class="text-sm text-muted-foreground">Tidak ada barang tersedia.</p>
        <div v-else class="grid gap-2 sm:grid-cols-2">
            <article v-for="product in results" :key="product.ulid" class="flex min-w-0 flex-col gap-2 rounded-md border p-3">
                <h3 class="break-words font-medium">{{ product.name }}</h3>
                <p class="text-sm">{{ rupiah(product.rental_price) }} / hari</p>
                <p class="text-xs text-muted-foreground">Tersedia untuk keranjang: {{ Math.max(0, remaining(product)) }} pcs</p>
                <Button type="button" variant="outline" size="sm" :disabled="disabled || remaining(product) <= 0" class="mt-auto" @click="emit('add', product)">+ Tambah</Button>
            </article>
        </div>
        <p class="text-xs text-muted-foreground">Maksimal 25 hasil. Gunakan pencarian untuk barang lainnya.</p>
    </section>
</template>
