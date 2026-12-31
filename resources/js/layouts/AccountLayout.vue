<script setup lang="ts">
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppContent from '@/components/AppContent.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import PwaInstallDialog from '@/components/PwaInstallDialog.vue';
</script>
<template>
    <AppShell variant="sidebar">
        <AppSidebar workspace="account" />
        <AppContent variant="sidebar" class="kesya-workspace min-w-0 overflow-x-clip">
            <AppSidebarHeader workspace="Pengaturan Akun" />
            <div class="mx-auto w-full max-w-5xl p-4 sm:p-6"><slot /></div>
        </AppContent>
        <Toaster />
        <PwaInstallDialog />
    </AppShell>
</template>
