<script setup lang="ts">
import { paymentStatusLabel, type PaymentState } from '@/lib/rentalPos';
defineProps<{ status: PaymentState['payment_status'] }>();
</script>
<template>
    <span :class="['inline-flex w-fit items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap', status === 'paid' ? 'border-green-600/25 bg-green-500/10 text-green-700 dark:text-green-400' : status === 'partial' ? 'border-amber-600/25 bg-amber-500/10 text-amber-700 dark:text-amber-400' : status === 'unpaid' ? 'border-red-600/25 bg-red-500/10 text-red-700 dark:text-red-400' : 'border-border text-muted-foreground']"><span class="size-1.5 rounded-full bg-current" aria-hidden="true" />{{ paymentStatusLabel(status) }}</span>
</template>
