<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ChartNoAxesColumnIncreasing } from '@lucide/vue';
import { rupiah } from '@/lib/rentalPos';
import { buildRevenueBuckets, compactRupiah, formatReportRange, formatShortReportDate, revenueScale, type RevenueDay } from '@/lib/revenuePresentation';

const props = defineProps<{ from: string; to: string; daily: RevenueDay[] }>();
const chart = computed(() => buildRevenueBuckets(props.from, props.to, props.daily));
const selected = ref(0);
watch(chart, ({ buckets }) => {
    // Start with the last day/bucket that contains a payment or refund.
    const index = buckets.findLastIndex(bucket => bucket.received > 0 || bucket.refunded > 0);
    selected.value = Math.max(0, index);
}, { immediate: true });
const active = computed(() => chart.value.buckets[selected.value]);
const scale = computed(() => revenueScale(chart.value.buckets.map(bucket => bucket.net)));
const zero = computed(() => scale.value.position(0));
const hasRefund = computed(() => props.daily.some(day => day.refunded > 0));
const hasNegative = computed(() => chart.value.buckets.some(bucket => bucket.net < 0));
const columns = computed(() => ({ gridTemplateColumns: 'repeat(' + Math.max(1, chart.value.buckets.length) + ', minmax(0, 1fr))' }));
function showLabel(index: number, count: number) {
    if (count <= 4) return true;
    return [0, Math.floor((count - 1) / 3), Math.floor((count - 1) * 2 / 3), count - 1].includes(index);
}
function geometry(net: number) {
    const position = scale.value.position(net);
    return { top: Math.min(zero.value, position) + '%', height: Math.abs(position - zero.value) + '%' };
}
</script>

<template>
    <section aria-labelledby="revenue-trend-title" class="min-w-0 rounded-xl border bg-card p-4 sm:p-5">
        <header class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 id="revenue-trend-title" class="font-semibold">Tren penerimaan</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">{{ chart.label }}{{ hasRefund ? ' · Uang masuk dikurangi refund' : '' }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                <span class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-primary" aria-hidden="true" />{{ hasRefund ? 'Penerimaan bersih' : 'Pendapatan' }}</span>
                <span v-if="hasNegative" class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-destructive" aria-hidden="true" />Refund melebihi pemasukan</span>
            </div>
        </header>

        <div v-if="daily.length && active" class="mt-4 min-w-0">
            <div class="mb-4 flex min-h-14 flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-lg bg-muted/60 px-3 py-2.5" aria-live="polite">
                <div class="min-w-0">
                    <p class="text-xs text-muted-foreground">{{ formatReportRange(active.from, active.to) }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums [overflow-wrap:anywhere]" :class="active.net < 0 ? 'text-destructive' : 'text-foreground'">{{ rupiah(active.net) }}</p>
                </div>
                <div class="space-y-0.5 text-xs tabular-nums text-muted-foreground">
                    <p>Masuk <strong class="font-medium text-foreground">{{ rupiah(active.received) }}</strong></p>
                    <p v-if="active.refunded > 0">Refund <strong class="font-medium text-foreground">{{ rupiah(active.refunded) }}</strong></p>
                </div>
            </div>
            <div class="grid grid-cols-[4.25rem_minmax(0,1fr)] gap-x-1 sm:grid-cols-[5rem_minmax(0,1fr)]">
                <div class="relative h-40 text-right text-[10px] tabular-nums text-muted-foreground sm:h-44 sm:text-xs" aria-hidden="true">
                    <span v-for="tick in scale.ticks" :key="tick" class="absolute right-2 -translate-y-1/2" :style="{ top: scale.position(tick) + '%' }">{{ compactRupiah(tick) }}</span>
                </div>
                <div class="relative h-40 min-w-0 sm:h-44">
                    <div v-for="tick in scale.ticks" :key="tick" class="pointer-events-none absolute inset-x-0 border-t"
                        :class="tick === 0 ? 'border-muted-foreground/60' : 'border-border/70'" :style="{ top: scale.position(tick) + '%' }" aria-hidden="true" />
                    <div class="absolute inset-0 grid gap-px sm:gap-0.5" :style="columns" role="group" aria-label="Pilih periode pada grafik">
                        <button v-for="(bucket, i) in chart.buckets" :key="bucket.from" type="button"
                            :aria-label="formatReportRange(bucket.from, bucket.to) + ', penerimaan bersih ' + rupiah(bucket.net)"
                            :aria-pressed="selected === i" :title="formatReportRange(bucket.from, bucket.to) + ': ' + rupiah(bucket.net)"
                            class="relative min-w-0 cursor-pointer rounded-sm outline-none transition-colors hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring"
                            :class="selected === i ? 'bg-accent/40' : ''"
                            @pointerenter="selected = i" @focus="selected = i" @click="selected = i">
                            <span v-if="bucket.net !== 0" class="absolute inset-x-[18%] mx-auto max-w-16 rounded-sm"
                                :class="bucket.net < 0 ? 'bg-destructive' : 'bg-primary'" :style="geometry(bucket.net)" aria-hidden="true" />
                            <span v-else class="absolute inset-x-[25%] mx-auto h-px max-w-8 bg-muted-foreground/60" :style="{ top: zero + '%' }" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <div aria-hidden="true" />
                <div class="mt-2 grid min-w-0 gap-px text-xs text-muted-foreground" :style="columns" aria-hidden="true">
                    <div v-for="(bucket, i) in chart.buckets" :key="bucket.from" class="flex min-w-0 justify-center">
                        <span v-if="showLabel(i, chart.buckets.length)" class="text-[10px] whitespace-nowrap sm:text-xs" :class="i === 0 ? 'self-start mr-auto' : i === chart.buckets.length - 1 ? 'ml-auto' : ''">{{ formatShortReportDate(bucket.from) }}</span>
                    </div>
                </div>
            </div>
        </div>
        <div v-else class="grid min-h-64 place-items-center py-6 text-center text-sm text-muted-foreground">
            <div class="space-y-2">
                <ChartNoAxesColumnIncreasing class="mx-auto size-9 text-primary/60" aria-hidden="true" />
                <p>Belum ada penerimaan pada periode ini.</p>
            </div>
        </div>
    </section>
</template>
