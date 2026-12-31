<script setup lang="ts">
import RentalListWorkspace from '@/components/pos/RentalListWorkspace.vue';
import { ADMIN_RENTALS_PATH, type RentalListProps } from '@/lib/rentalManagement';
import { dashboard } from '@/routes/admin';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Riwayat Transaksi', href: ADMIN_RENTALS_PATH }] } });

const props = defineProps<RentalListProps>();
</script>

<template>
    <RentalListWorkspace v-bind="props" workspace="admin" />
</template>
