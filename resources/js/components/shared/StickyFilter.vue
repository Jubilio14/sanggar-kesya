<script setup lang="ts">
import { ChevronDown, ListFilter } from '@lucide/vue';
import { ref, useId } from 'vue';

withDefaults(defineProps<{ label?: string }>(), { label: 'Filter' });
const expanded = ref(false);
const contentId = useId();
</script>

<template>
    <section class="kesya-sticky-filter" :aria-label="label">
        <button type="button" class="kesya-sticky-filter-toggle"
            :aria-expanded="expanded" :aria-controls="contentId" @click="expanded = !expanded">
            <span class="flex items-center gap-2 font-medium"><ListFilter class="size-4" aria-hidden="true" /> {{ label }}</span>
            <ChevronDown :class="['size-4 text-muted-foreground transition-transform', expanded && 'rotate-180']" aria-hidden="true" />
        </button>
        <div :id="contentId" class="kesya-sticky-filter-content" :data-expanded="expanded">
            <slot />
        </div>
    </section>
</template>
