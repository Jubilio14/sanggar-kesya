<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import RentalWorkspaceDialog from '@/components/pos/RentalWorkspaceDialog.vue';
import { index } from '@/routes/pos/rentals';
import type { RentalDetail } from '@/lib/rentalManagement';
const props = defineProps<RentalDetail>();
</script>
<template>
    <Head title="Detail transaksi" />
    <main class="mx-auto max-w-3xl space-y-4">
        <Button as-child variant="ghost" size="sm"><Link :href="index({ query: { view: 'history' } })"><ArrowLeft class="size-4" /> Kembali ke riwayat</Link></Button>
        <header><h1 class="text-xl font-semibold">Detail transaksi</h1><p class="text-sm text-muted-foreground">{{ rental.receipt_number }}</p></header>
        <RentalWorkspaceDialog :key="rental.ulid" :detail="props" standalone />
    </main>
</template>
