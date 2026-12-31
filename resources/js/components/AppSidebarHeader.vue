<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';
withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[]; workspace?: string }>(), { breadcrumbs: () => [], workspace: 'Admin Panel' });
</script>
<template>
    <header class="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-3 border-b bg-card px-4 sm:px-6">
        <SidebarTrigger class="size-9 shrink-0" aria-label="Buka atau tutup navigasi" />
        <span class="h-5 w-px shrink-0 bg-border" aria-hidden="true" />
        <div class="min-w-0 flex-1 overflow-hidden">
            <Breadcrumbs v-if="breadcrumbs.length" :breadcrumbs="breadcrumbs" />
            <span v-else class="text-sm font-medium">{{ workspace }}</span>
        </div>
    </header>
</template>
