<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const props = withDefaults(defineProps<{ items: NavItem[]; label?: string }>(), { label: 'Navigasi' });
const page = usePage();
const { setOpenMobile } = useSidebar();

function matches(item: NavItem): boolean {
    const current = new URL(page.url, 'http://localhost');
    const target = new URL(toUrl(item.href), 'http://localhost');
    if (target.search) {
        return current.pathname === target.pathname && [...target.searchParams].every(([key, value]) => current.searchParams.get(key) === value);
    }
    // Prefer a specific route / filter over a broader list link.
    if (props.items.some(other => {
        if (other === item) return false;
        const url = new URL(toUrl(other.href), 'http://localhost');
        return url.pathname === current.pathname &&
            (url.search ? [...url.searchParams].every(([key, value]) => current.searchParams.get(key) === value) : url.pathname !== target.pathname);
    })) return false;
    return current.pathname === target.pathname || !!item.matchChildren && current.pathname.startsWith(target.pathname + '/');
}
</script>

<template>
    <SidebarGroup class="px-3 py-0 group-data-[collapsible=icon]:px-1">
        <SidebarGroupLabel class="mb-1 text-[11px] font-semibold tracking-wide">{{ label }}</SidebarGroupLabel>
        <SidebarMenu class="gap-1">
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton as-child :is-active="matches(item)" :tooltip="item.title" class="h-10 gap-3 rounded-lg px-3">
                    <a v-if="item.fullPage" :href="toUrl(item.href)" :data-test="item.testId" :aria-current="matches(item) ? 'page' : undefined">
                        <component :is="item.icon" /><span>{{ item.title }}</span>
                    </a>
                    <Link v-else :href="item.href" :data-test="item.testId" :aria-current="matches(item) ? 'page' : undefined" @click="setOpenMobile(false)">
                        <component :is="item.icon" /><span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
