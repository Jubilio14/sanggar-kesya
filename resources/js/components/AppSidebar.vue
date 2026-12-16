<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import {
    ArrowRightLeft,
    LayoutGrid,
    Users,
    Shirt,
    Contact,
    Settings,
    Receipt,
    Wallet,
    ChartColumn,
} from "@lucide/vue";
import AppLogo from "@/components/AppLogo.vue";
import NavMain from "@/components/NavMain.vue";
import NavUser from "@/components/NavUser.vue";
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from "@/components/ui/sidebar";
import { dashboard } from "@/routes/admin";
import { index as catalogIndex } from "@/routes/admin/catalog";
import { index as customersIndex } from "@/routes/admin/customers";
import { index as revenueReport } from "@/routes/admin/revenue-report";
import { index as paymentMethods } from "@/routes/admin/payment-methods";
import { index as usersIndex } from "@/routes/admin/users";
import { show as receiptTemplate } from "@/routes/admin/receipt-template";
import { show as rentalSettings } from "@/routes/admin/rental-settings";
import { dashboard as posDashboard } from "@/routes/pos";
import type { NavItem } from "@/types";

const mainNavItems: NavItem[] = [
    {
        title: "Dashboard",
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: "Barang & Stok",
        href: catalogIndex(),
        icon: Shirt,
    },
    {
        title: "Customer",
        href: customersIndex(),
        icon: Contact,
    },
    {
        title: "Manajemen Pengguna",
        href: usersIndex(),
        icon: Users,
    },
    {
        title: "Pengaturan Penyewaan",
        href: rentalSettings(),
        icon: Settings,
    },
    {
        title: "Metode Pembayaran",
        href: paymentMethods(),
        icon: Wallet,
    },
    {
        title: "Laporan Pendapatan",
        href: revenueReport(),
        icon: ChartColumn,
    },
    {
        title: "Template Nota",
        href: receiptTemplate(),
        icon: Receipt,
    },
    {
        title: "Buka Kasir",
        href: posDashboard(),
        icon: ArrowRightLeft,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
