<script setup lang="ts">
import { ChevronRight, Wallet } from '@lucide/vue';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import { rupiah } from '@/lib/rentalPos';
import { paymentShare, type RevenueBreakdown } from '@/lib/revenuePresentation';

defineProps<{ methods: RevenueBreakdown[]; received: number; selected: string; resetKey: string; disabled: boolean }>();
const emit = defineEmits<{ select: [method: string] }>();
</script>

<template>
    <section aria-labelledby="revenue-methods-title" class="flex min-w-0 flex-col overflow-hidden rounded-xl border bg-card">
        <header class="shrink-0 px-4 pt-4 pb-3 sm:px-5 sm:pt-5">
            <h2 id="revenue-methods-title" class="font-semibold">Metode pembayaran</h2>
            <p class="mt-0.5 text-xs text-muted-foreground">Proporsi uang masuk per metode</p>
        </header>
        <ScrollRegion :reset-key="resetKey" label="Metode pembayaran" viewport-class="max-h-[min(36dvh,17rem)]" class="min-h-0">
            <div v-if="methods.length" class="divide-y px-4 sm:px-5">
                <div v-for="item in methods" :key="item.method" class="space-y-2 py-3 first:pt-1">
                    <div class="flex min-w-0 flex-wrap items-start justify-between gap-x-2 gap-y-1">
                        <button type="button" :disabled="disabled" :aria-pressed="selected === item.method" :aria-label="(selected === item.method ? 'Hapus filter: ' : 'Filter laporan: ') + item.name"
                            class="flex min-w-0 items-center gap-1 rounded-sm text-left text-sm font-semibold text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60"
                            @click="emit('select', item.method)">
                            <span class="min-w-0 [overflow-wrap:anywhere]">{{ item.name }}</span><ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
                        </button>
                        <span class="min-w-0 text-sm font-semibold tabular-nums [overflow-wrap:anywhere]">{{ rupiah(item.received) }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                            <div class="h-full rounded-full bg-primary" :style="{ width: paymentShare(item.received, received) + '%' }" />
                        </div>
                        <span class="w-12 shrink-0 text-right text-xs tabular-nums text-muted-foreground">{{ paymentShare(item.received, received).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</span>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-x-2 text-xs text-muted-foreground">
                        <span>{{ item.movements }} catatan{{ item.is_active === false ? ' · Nonaktif' : '' }}</span>
                        <span v-if="item.refunded > 0">Refund {{ rupiah(item.refunded) }}</span>
                    </div>
                    <p v-if="item.refunded !== 0" class="text-xs text-muted-foreground">Bersih <strong class="font-semibold" :class="item.net < 0 ? 'text-destructive' : 'text-foreground'">{{ rupiah(item.net) }}</strong></p>
                </div>
            </div>
            <div v-else class="grid min-h-44 place-items-center px-4 text-center text-sm text-muted-foreground">
                <div class="space-y-2"><Wallet class="mx-auto size-7 text-primary/60" aria-hidden="true" /><p>Belum ada pembayaran.</p></div>
            </div>
        </ScrollRegion>
        <div class="mt-auto shrink-0 border-t px-4 py-3 sm:px-5">
            <p class="flex flex-wrap items-center justify-between gap-2 text-sm"><span class="text-muted-foreground">Total uang masuk</span><strong class="min-w-0 tabular-nums [overflow-wrap:anywhere]">{{ rupiah(received) }}</strong></p>
        </div>
    </section>
</template>
