<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Activity, Building2, ArrowRightLeft, LayoutGrid, Users, Shirt, Contact, Receipt, Wallet, ChartColumn, Plus, PackageCheck, CalendarClock, History, Printer, UserRound, X } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { dashboard } from '@/routes/admin';
import { ADMIN_RENTALS_PATH } from '@/lib/rentalManagement';
import { index as catalogIndex } from '@/routes/admin/catalog';
import { index as customersIndex } from '@/routes/admin/customers';
import { index as revenueReport } from '@/routes/admin/revenue-report';
import { index as paymentMethods } from '@/routes/admin/payment-methods';
import { index as usersIndex } from '@/routes/admin/users';
import { show as receiptTemplate } from '@/routes/admin/receipt-template';
import { dashboard as posDashboard } from '@/routes/pos';
import { create as createRental, index as rentalIndex } from '@/routes/pos/rentals';
import { index as monitoringIndex } from '@/routes/pos/monitoring';
import { show as printerSettings } from '@/routes/pos/printer';
import { edit as editProfile } from '@/routes/profile';
import type { NavItem } from '@/types';

const props = withDefaults(defineProps<{ workspace?: 'admin' | 'pos' | 'account' }>(), { workspace: 'admin' });
const page = usePage();
const { setOpenMobile, isMobile } = useSidebar();
const admin = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    { title: 'Master Barang', href: catalogIndex(), icon: Shirt, matchChildren: true },
    { title: 'Master Instansi', href: '/admin/institutions', icon: Building2, matchChildren: true },
    { title: 'Pelanggan', href: customersIndex(), icon: Contact, matchChildren: true },
    { title: 'Laporan Pendapatan', href: revenueReport(), icon: ChartColumn },
    { title: 'Riwayat Transaksi', href: ADMIN_RENTALS_PATH, icon: History },
    { title: 'Log Aktivitas', href: '/admin/activity-log', icon: Activity },
];
const management = [
    { title: 'Manajemen Pengguna', href: usersIndex(), icon: Users, matchChildren: true },
    { title: 'Metode Pembayaran', href: paymentMethods(), icon: Wallet, matchChildren: true },
    { title: 'Template Nota', href: receiptTemplate(), icon: Receipt },
];
const pos = [
    { title: 'Beranda Kasir', href: posDashboard(), icon: LayoutGrid },
    { title: 'Sewa Baru', href: createRental(), icon: Plus, testId: 'pos-new-rental' },
    { title: 'Pengembalian', href: rentalIndex({ query: { status: 'active' } }), icon: PackageCheck },
    { title: 'Monitoring', href: monitoringIndex(), icon: CalendarClock },
    { title: 'Riwayat Transaksi', href: rentalIndex(), icon: History, matchChildren: true },
];
const tools: NavItem[] = [
    { title: 'Printer', href: printerSettings().url, icon: Printer, fullPage: true },
    { title: 'Akun', href: editProfile(), icon: UserRound, matchChildren: true },
];
const switchItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [];
    if (props.workspace !== 'pos') items.push({ title: 'Buka Kasir', href: posDashboard(), icon: ArrowRightLeft });
    if (props.workspace !== 'admin' && page.props.auth.user.is_superadmin) items.push({ title: 'Admin Panel', href: dashboard(), icon: ArrowRightLeft, testId: 'open-admin' });
    return items;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <SidebarHeader class="border-b border-sidebar-border px-3 py-4 group-data-[collapsible=icon]:px-1">
            <SidebarMenu>
                <SidebarMenuItem class="flex items-center gap-1">
                    <SidebarMenuButton size="lg" as-child class="min-w-0 h-11 px-1">
                        <Link :href="workspace === 'admin' ? dashboard() : posDashboard()" @click="setOpenMobile(false)">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                    <button v-if="isMobile" type="button" aria-label="Tutup navigasi" class="shrink-0 rounded-md p-2 hover:bg-sidebar-accent" @click="setOpenMobile(false)"><X class="size-5" /></button>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>
        <SidebarContent class="gap-4 py-4">
            <template v-if="workspace === 'admin'">
                <NavMain label="Pengelolaan" :items="admin" />
                <NavMain label="Pengaturan" :items="management" />
            </template>
            <template v-else-if="workspace === 'pos'">
                <NavMain label="Operasional" :items="pos" />
                <NavMain label="Perangkat & akun" :items="tools" />
            </template>
            <NavMain v-if="switchItems.length" label="Workspace" :items="switchItems" />
        </SidebarContent>
        <SidebarFooter class="border-t border-sidebar-border p-2">
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
