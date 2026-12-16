<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { rupiah, type CartLine } from '@/lib/rentalPos';
defineProps<{ cart: CartLine[]; days: number; disabled: boolean }>();
const emit = defineEmits<{ quantity: [ulid: string, value: number]; remove: [ulid: string] }>();
</script>
<template>
    <section class="space-y-3 rounded-lg border p-4">
        <h2 class="font-semibold">Keranjang ({{ cart.length }})</h2>
        <p v-if="!cart.length" class="text-sm text-muted-foreground">Belum ada barang dipilih.</p>
        <article v-for="line in cart" :key="line.ulid" class="space-y-2 border-b pb-3 last:border-0 last:pb-0">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                <p class="break-words font-medium">{{ line.name }}</p>
                <p class="text-xs text-muted-foreground">{{ rupiah(line.rental_price) }}/hari × {{ line.quantity }} unit × {{ days }} hari</p>
                </div>
                <span class="text-sm font-medium">{{ rupiah(line.rental_price * line.quantity * days) }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button type="button" variant="outline" size="sm" :aria-label="`Kurangi ${line.name}`" :disabled="disabled || line.quantity <= 1" @click="emit('quantity', line.ulid, line.quantity - 1)">−</Button>
                <span class="min-w-8 text-center text-sm tabular-nums">{{ line.quantity }}</span>
                <Button type="button" variant="outline" size="sm" :aria-label="`Tambah ${line.name}`" :disabled="disabled || line.quantity >= line.available_quantity" @click="emit('quantity', line.ulid, line.quantity + 1)">+</Button>
                <Button type="button" variant="ghost" size="sm" class="ml-auto text-destructive" :disabled="disabled" @click="emit('remove', line.ulid)">Hapus</Button>
            </div>
            <p v-if="line.quantity > line.available_quantity" class="text-sm text-destructive">Stok berubah. Kurangi jumlah atau hapus barang.</p>
        </article>
    </section>
</template>
