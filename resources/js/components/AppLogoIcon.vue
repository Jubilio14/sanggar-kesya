<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
defineOptions({ inheritAttrs: false });
defineProps<{ className?: HTMLAttributes['class'] }>();
</script>
<template>
    <img src="/images/kesya-logo.png" alt="" :class="['size-10 shrink-0 object-contain', className]" v-bind="$attrs" />
</template>
