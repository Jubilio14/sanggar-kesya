<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRightLeft, CalendarClock, ChevronDown, History, PackageCheck, Printer, ShoppingBag } from '@lucide/vue';
import { computed } from 'vue';
import { isReturnsView } from '@/lib/rentalManagement';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Toaster } from '@/components/ui/sonner';
import PwaInstallDialog from '@/components/PwaInstallDialog.vue';
import { dashboard as adminDashboard } from '@/routes/admin';
import { dashboard } from '@/routes/pos';
import { index as rentals, create } from '@/routes/pos/rentals';
import { index as monitoring } from '@/routes/pos/monitoring';
import { show as printer } from '@/routes/pos/printer';

const page = usePage();
const user = computed(() => page.props.auth.user);
const current = computed(() => new URL(page.url, 'http://localhost'));
const terminal = computed(() => [dashboard().url, create().url].includes(current.value.pathname));
const nav = computed(() => [
    { label: 'Kasir', href: dashboard(), icon: ShoppingBag, active: terminal.value, test: 'pos-new-rental' },
    { label: 'Pengembalian', href: rentals({ query: { view: 'returns', status: 'active' } }), icon: PackageCheck, active: current.value.pathname === rentals().url && isReturnsView(page.url) },
    { label: 'Monitoring', href: monitoring(), icon: CalendarClock, active: current.value.pathname === monitoring().url },
    { label: 'Riwayat', href: rentals(), icon: History, active: !terminal.value && current.value.pathname.startsWith(rentals().url) && !(current.value.pathname === rentals().url && isReturnsView(page.url)) },
]);
</script>

<template>
    <div :class="['kesya-workspace pos-shell', { 'pos-shell--terminal': terminal }]">
        <header class="pos-topbar">
            <Link :href="dashboard()" class="pos-brand" aria-label="Sanggar Kesya — kasir">
                <AppLogoIcon class="size-12" />
                <span class="min-w-0">
                    <span class="block truncate text-[15px] font-semibold leading-tight tracking-tight">Sanggar Kesya</span>
                </span>
            </Link>
            <nav aria-label="Navigasi kasir" class="pos-nav">
                <Link v-for="item in nav" :key="item.label" :href="item.href"
                    :data-test="item.test" :aria-current="item.active ? 'page' : undefined"
                    :class="['pos-nav-link', { 'pos-nav-link--active': item.active }]">
                    <component :is="item.icon" class="size-[19px] shrink-0" />
                    <span>{{ item.label }}</span>
                </Link>
            </nav>
            <div class="pos-account">
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button type="button" class="flex min-h-11 max-w-[190px] items-center gap-2 rounded-lg border bg-card px-3 py-2 hover:bg-muted" aria-label="Menu akun dan perangkat" data-test="sidebar-menu-button">
                            <span class="grid size-7 shrink-0 place-items-center rounded-md bg-accent text-xs font-semibold text-accent-foreground">{{ user.name.slice(0, 1).toUpperCase() }}</span>
                            <span class="hidden truncate text-sm font-medium sm:block">{{ user.name }}</span>
                            <ChevronDown class="size-4 shrink-0 text-muted-foreground" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent class="min-w-56 rounded-lg" align="end">
                        <DropdownMenuItem as-child>
                            <a :href="printer().url"><Printer class="mr-2 size-4" /> Printer</a>
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="user.is_superadmin" as-child>
                            <Link :href="adminDashboard()" data-test="open-admin"><ArrowRightLeft class="mr-2 size-4" /> Admin Panel</Link>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <UserMenuContent :user="user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
        <div :class="terminal ? 'pos-terminal-body' : 'mx-auto w-full flex-1 p-4 sm:p-6 xl:p-8'"><slot /></div>
        <Toaster position="top-center" :visible-toasts="1" :mobile-offset="16" close-button />
        <PwaInstallDialog />
    </div>
</template>
