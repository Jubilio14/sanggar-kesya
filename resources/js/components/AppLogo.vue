<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
</script>

<template>
    <div class="flex size-10 group-data-[collapsible=icon]:size-8 shrink-0 items-center justify-center">
        <AppLogoIcon class="size-full" />
    </div>
    <div class="ml-1 grid min-w-0 flex-1 text-left group-data-[collapsible=icon]:hidden">
        <span class="truncate text-[15px] font-semibold leading-tight tracking-tight">Sanggar Kesya</span>
        <span class="mt-0.5 truncate text-[10px] text-muted-foreground">Penyewaan busana</span>
    </div>
</template>
