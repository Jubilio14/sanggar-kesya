<script setup lang="ts">
import { computed } from 'vue';
import { statusLabel } from '@/lib/rentalManagement';
const props = defineProps<{ status: string }>();
const style = computed(() => {
    switch (props.status) {
        case 'active': return 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:border-amber-800 dark:text-amber-200';
        case 'completed': return 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:border-emerald-800 dark:text-emerald-200';
        case 'cancelled': return 'bg-rose-50 text-rose-800 border-rose-200 dark:bg-rose-950/60 dark:border-rose-800 dark:text-rose-200';
        default: return 'bg-muted text-muted-foreground border-border';
    }
});
</script>
<template>
    <span :class="['inline-flex w-fit shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium', style]"><span aria-hidden="true" class="size-1.5 rounded-full bg-current" />{{ statusLabel(status) }}</span>
</template>
