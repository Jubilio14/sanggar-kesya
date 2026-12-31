<script setup lang="ts">
import { computed } from 'vue';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { router, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import FilterSelect from './FilterSelect.vue';
import { PAGE_SIZES, pageNumbers, pageUrl, type PageMeta } from '@/lib/pagination';

const props = withDefaults(defineProps<{
    page: PageMeta;
    label?: string;
    pageKey?: string;
    sizes?: readonly number[];
    disabled?: boolean;
    local?: boolean;
    compact?: boolean;
}>(), { label: 'data', pageKey: 'page', sizes: () => PAGE_SIZES });
const emit = defineEmits<{ change: [page: number, perPage: number] }>();
const inertia = usePage();
const options = computed(() => props.sizes.map(size => ({ value: String(size), label: String(size) })));
const numbers = computed(() => pageNumbers(props.page.current_page, props.page.last_page));
function navigate(number: number, size = props.page.per_page) {
    if (props.disabled || number < 1 || number > props.page.last_page) return;
    if (props.local) emit('change', number, size);
    else router.get(pageUrl(inertia.url, number, size, props.pageKey), {}, { preserveState: true, preserveScroll: true });
}
</script>
<template>
    <div :class="['flex shrink-0 flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground', compact ? 'py-1' : 'rounded-lg border bg-card px-3 py-2.5 sm:text-sm']">
        <p class="tabular-nums" aria-live="polite">Menampilkan <strong class="font-medium text-foreground">{{ page.from ?? 0 }}–{{ page.to ?? 0 }}</strong> dari {{ page.total }} {{ label }}</p>
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <div class="flex items-center gap-1.5"><span>Per halaman</span><div class="w-[4.5rem]"><FilterSelect :model-value="String(page.per_page)" label="Jumlah per halaman" :options="options" :searchable="false" :disabled="disabled" @update:model-value="navigate(1, Number($event))" /></div></div>
            <nav :aria-label="'Halaman ' + label" class="flex items-center gap-1">
                <Button type="button" variant="outline" size="icon" aria-label="Halaman sebelumnya" class="size-9" :disabled="disabled || page.current_page <= 1" @click="navigate(page.current_page - 1)"><ChevronLeft class="size-4" /></Button>
                <template v-if="!compact">
                    <template v-for="number in numbers" :key="number">
                        <span v-if="typeof number === 'string'" class="hidden px-1 sm:inline">…</span>
                        <Button v-else type="button" :variant="number === page.current_page ? 'default' : 'outline'" :aria-current="number === page.current_page ? 'page' : undefined" class="hidden h-9 min-w-9 px-2 sm:inline-flex" :disabled="disabled || number === page.current_page" @click="navigate(number)">{{ number }}</Button>
                    </template>
                </template>
                <span :class="compact ? 'px-1' : 'px-1 sm:hidden'">{{ page.current_page }}/{{ page.last_page }}</span>
                <Button type="button" variant="outline" size="icon" aria-label="Halaman berikutnya" class="size-9" :disabled="disabled || page.current_page >= page.last_page" @click="navigate(page.current_page + 1)"><ChevronRight class="size-4" /></Button>
                <Button v-if="page.current_page > page.last_page" type="button" variant="outline" size="sm" :disabled="disabled" @click="navigate(1)">Ke halaman awal</Button>
            </nav>
        </div>
    </div>
</template>
