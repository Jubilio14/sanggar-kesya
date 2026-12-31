<script setup lang="ts">
import { Pencil, ShoppingBag, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import ProductThumbnail from '@/components/pos/ProductThumbnail.vue';
import { cartItemSubtotal, effectiveDailyRate, rupiah, type CartLine } from '@/lib/rentalPos';
const props = defineProps<{ cart: CartLine[]; days: number; rate: number | null; validDates: boolean; disabled: boolean }>();
const emit = defineEmits<{ edit: [line: CartLine, trigger: HTMLElement]; remove: [key: string] }>();
function lineTotal(line: CartLine) {
    if (line.unavailable || !props.validDates) return '—';
    const amount = cartItemSubtotal(line.quantity, effectiveDailyRate(line, props.rate), props.days);
    return amount === null ? '—' : rupiah(amount);
}
</script>
<template>
    <div v-if="!cart.length" class="flex min-h-40 flex-1 flex-col items-center justify-center gap-3 px-4 py-8 text-center text-muted-foreground">
        <span class="grid size-14 place-items-center rounded-full bg-muted"><ShoppingBag class="size-7" /></span>
        <p class="font-medium text-foreground">Keranjang kosong</p>
        <p class="text-xs">Ketuk jenis barang untuk menambahkannya.</p>
    </div>
    <div v-else class="divide-y">
        <article v-for="line in cart" :key="line.key" class="flex items-start gap-1 px-3 py-2 sm:px-4">
            <button type="button" class="group flex min-w-0 flex-1 cursor-pointer items-start gap-3 rounded-lg p-2 text-left hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-default disabled:hover:bg-transparent"
                :disabled="disabled || line.unavailable" :aria-label="'Edit ' + line.name + ', ' + line.quantity + ' barang'" @click="emit('edit', line, $event.currentTarget as HTMLElement)">
                <ProductThumbnail :src="line.image_url" class="size-11" />
                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="min-w-0 break-words font-semibold">{{ line.name }}</span>
                        <span class="rounded-md bg-accent px-1.5 py-0.5 text-xs font-semibold tabular-nums text-accent-foreground">×{{ line.quantity }}</span>
                    </span>
                    <span class="mt-1 block text-xs text-muted-foreground">{{ effectiveDailyRate(line, rate) !== null ? rupiah(effectiveDailyRate(line, rate)!) + '/hari' : 'Tarif belum diatur' }} · {{ validDates ? days + ' hari' : 'Tanggal belum valid' }}</span>
                    <span v-if="line.notes" class="mt-1 block line-clamp-2 break-words text-xs text-muted-foreground">{{ line.notes }}</span>
                    <span v-if="line.unavailable" class="mt-1 block text-xs text-destructive">Barang tidak tersedia. Hapus dari keranjang.</span>
                </span>
                <span class="flex max-w-[42%] shrink-0 flex-col items-end gap-2 text-right">
                    <span class="break-words text-sm font-semibold tabular-nums">{{ lineTotal(line) }}</span>
                    <Pencil v-if="!line.unavailable" class="size-3.5 text-muted-foreground transition-colors group-hover:text-primary" aria-hidden="true" />
                </span>
            </button>
            <Button type="button" variant="ghost" class="mt-1 size-10 shrink-0 p-0 text-destructive" :disabled="disabled" :aria-label="'Hapus ' + line.name" @click="emit('remove', line.key)"><Trash2 class="size-4" /></Button>
        </article>
    </div>
</template>
