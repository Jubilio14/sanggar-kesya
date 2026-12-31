<script setup lang="ts">
import { ChevronDown, ChevronUp } from '@lucide/vue';
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(defineProps<{
    label: string;
    viewportClass?: string;
    resetKey?: string | number;
}>(), { viewportClass: 'max-h-[min(56dvh,34rem)]' });
const viewport = ref<HTMLElement>();
const content = ref<HTMLElement>();
const above = ref(false);
const below = ref(false);
let observer: ResizeObserver | undefined;

function measure() {
    const el = viewport.value;
    if (!el) return;
    above.value = el.scrollTop > 2;
    below.value = el.scrollHeight - el.clientHeight - el.scrollTop > 2;
}
function step(direction: number) {
    const el = viewport.value;
    if (el) el.scrollBy({ top: direction * Math.max(80, el.clientHeight * .8), behavior: 'auto' });
}
onMounted(() => {
    observer = new ResizeObserver(measure);
    if (viewport.value) observer.observe(viewport.value);
    if (content.value) observer.observe(content.value);
    measure();
});
onBeforeUnmount(() => observer?.disconnect());
watch(() => props.resetKey, async () => {
    await nextTick();
    if (viewport.value) viewport.value.scrollTop = 0;
    measure();
});
</script>

<template>
    <div class="flex min-h-0 min-w-0 flex-col">
        <div ref="viewport" :class="cn('kesya-scroll min-h-0 min-w-0 overflow-auto', viewportClass)" role="region"
            :aria-label="label" :tabindex="above || below ? 0 : undefined" @scroll.passive="measure">
            <div ref="content" class="min-w-0"><slot /></div>
        </div>
        <div v-if="above || below" class="flex shrink-0 items-center justify-between gap-1 border-t bg-card px-2 py-1 text-xs text-muted-foreground" aria-live="polite">
            <button v-if="above" type="button" class="flex cursor-pointer items-center gap-1 rounded px-2 py-1 hover:bg-accent focus-visible:ring-2" @click="step(-1)"><ChevronUp class="size-4" /> Ke atas</button>
            <span v-else>Geser untuk melihat</span>
            <button v-if="below" type="button" class="ml-auto flex cursor-pointer items-center gap-1 rounded px-2 py-1 font-medium text-primary hover:bg-accent focus-visible:ring-2" @click="step(1)">Masih ada di bawah <ChevronDown class="size-4" /></button>
            <span v-else class="ml-auto">Bagian akhir</span>
        </div>
    </div>
</template>
