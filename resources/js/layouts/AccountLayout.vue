<script setup lang="ts">
import WorkspaceHeader from '@/components/WorkspaceHeader.vue';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <WorkspaceHeader workspace="account" />
        <main class="mx-auto max-w-5xl p-4 sm:p-6">
            <slot />
        </main>
        <Toaster />
    </div>
</template>
