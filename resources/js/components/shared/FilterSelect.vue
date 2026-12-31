<script setup lang="ts">
import { Check, ChevronDown, Search } from '@lucide/vue';
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui';
import { computed, nextTick, ref, watch } from 'vue';
import ScrollRegion from './ScrollRegion.vue';

const props = withDefaults(defineProps<{
    id?: string;
    label: string;
    modelValue: string;
    options: { value: string; label: string }[];
    disabled?: boolean;
    searchable?: boolean;
}>(), { searchable: true });
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const open = ref(false);
const search = ref('');
const searchInput = ref<HTMLInputElement>();
const optionsRoot = ref<HTMLElement>();
const selected = computed(() => props.options.find(o => o.value === props.modelValue)?.label ?? props.label);
const visible = computed(() => props.options.filter(o => o.label.toLocaleLowerCase('id-ID').includes(search.value.trim().toLocaleLowerCase('id-ID'))));
watch(open, async value => {
    search.value = '';
    if (value) {
        await nextTick();
        if (props.searchable) searchInput.value?.focus();
    }
});
function pick(value: string) { emit('update:modelValue', value); open.value = false; }
function move(event: KeyboardEvent, direction: number) {
    const buttons = Array.from(optionsRoot.value?.querySelectorAll<HTMLButtonElement>('button[data-option]') ?? []);
    if (!buttons.length) return;
    event.preventDefault();
    const current = buttons.indexOf(document.activeElement as HTMLButtonElement);
    if (direction === -1 && current === 0 && props.searchable) { searchInput.value?.focus(); return; }
    buttons[Math.max(0, Math.min(buttons.length - 1, current < 0 ? (direction > 0 ? 0 : buttons.length - 1) : current + direction))]?.focus();
}
</script>
<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child>
            <button :id="id" type="button" :disabled="disabled" :aria-label="label + ': ' + selected" :aria-expanded="open"
                class="flex h-10 w-full min-w-0 cursor-pointer items-center justify-between gap-2 rounded-lg border bg-card px-3 text-left text-sm hover:border-primary focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50">
                <span class="truncate">{{ selected }}</span><ChevronDown :class="['size-4 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180']" />
            </button>
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent :aria-label="label" align="start" :side-offset="6" :collision-padding="12"
                class="kesya-filter-popup z-[80] flex min-h-0 flex-col gap-1 rounded-lg border bg-card p-1.5 shadow-lg outline-none"
                @keydown.down="move($event, 1)" @keydown.up="move($event, -1)">
                <div v-if="searchable" class="relative shrink-0">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input ref="searchInput" v-model="search" type="search" maxlength="100" aria-label="Cari opsi" placeholder="Cari opsi…" class="h-9 w-full rounded-md border bg-background pr-2 pl-8 text-sm focus-visible:ring-2 focus-visible:ring-ring" />
                </div>
                <ScrollRegion :label="'Opsi ' + label" viewport-class="max-h-[min(13.25rem,45dvh)]" :reset-key="search">
                    <div ref="optionsRoot" class="space-y-0.5">
                        <button v-for="option in visible" :key="option.value" data-option type="button" :aria-pressed="modelValue === option.value"
                            :class="['flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-md px-3 py-2 text-left text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-inset', modelValue === option.value && 'bg-accent font-medium text-accent-foreground']" @click="pick(option.value)">
                            <span class="min-w-0 break-words">{{ option.label }}</span><Check v-if="modelValue === option.value" class="size-4 shrink-0" />
                        </button>
                        <p v-if="!visible.length" class="px-3 py-4 text-center text-sm text-muted-foreground">Opsi tidak ditemukan.</p>
                    </div>
                </ScrollRegion>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
