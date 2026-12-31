<script setup lang="ts">
import RentalTerminal from '@/components/pos/RentalTerminal.vue';
defineProps<{ today: string }>();
</script>

<template>
    <RentalTerminal :today="today" />
</template>
