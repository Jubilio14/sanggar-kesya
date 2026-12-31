<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';
defineProps<{ title?: string; description?: string }>();
</script>
<template>
    <div class="min-h-svh bg-background lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,0.95fr)]">
        <main class="flex min-h-svh flex-col justify-center px-6 py-10 sm:px-12 lg:px-16">
            <div class="mx-auto flex w-full max-w-sm flex-col">
                <Link :href="home()" class="mb-12 flex w-fit items-center gap-3 sm:mb-16">
                    <AppLogoIcon class="size-20" />
                    <span>
                        <span class="block text-lg font-semibold tracking-tight">Sanggar Kesya</span>
                        <span class="block text-xs text-muted-foreground">Penyewaan busana</span>
                    </span>
                </Link>
                <div class="mb-8 space-y-3">
                    <h1 class="kesya-editorial text-4xl leading-tight sm:text-[2.65rem]">{{ title }}</h1>
                    <p class="text-sm leading-relaxed text-muted-foreground">{{ description }}</p>
                </div>
                <slot />
            </div>
        </main>
        <aside class="relative m-3 hidden min-h-[calc(100svh-1.5rem)] overflow-hidden rounded-2xl bg-secondary lg:block" aria-hidden="true">
            <img src="/images/kesya-login.webp" alt="" class="absolute inset-0 size-full object-cover object-center" fetchpriority="high" />
            <div class="absolute inset-x-0 bottom-0 bg-[#3b202c]/90 px-10 py-7 text-white">
                <p class="kesya-editorial text-3xl">Sanggar Kesya</p>
                <p class="mt-2 text-sm text-white/85">Penyewaan busana untuk setiap momen istimewa.</p>
            </div>
        </aside>
    </div>
</template>
