<script setup lang="ts">
import { Shirt } from '@lucide/vue';
import { ref, watch } from 'vue';
const props = defineProps<{ src?: string | null }>();
const failed = ref(false);
watch(() => props.src, () => { failed.value = false; });
</script>
<template>
    <div class="relative grid shrink-0 place-items-center overflow-hidden rounded-md bg-accent/60 text-accent-foreground">
        <img v-if="src && !failed" :src="src" alt="" loading="lazy" decoding="async" class="absolute inset-0 size-full object-contain" @error="failed = true" />
        <Shirt v-else class="size-[40%] max-w-12 max-h-12 opacity-70" aria-hidden="true" />
    </div>
</template>
