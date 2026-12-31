<script setup lang="ts">
import RentalListWorkspace from '@/components/pos/RentalListWorkspace.vue';
import type { RentalListProps } from '@/lib/rentalManagement';

const props = defineProps<RentalListProps>();
</script>

<template>
    <RentalListWorkspace v-bind="props" />
</template>
