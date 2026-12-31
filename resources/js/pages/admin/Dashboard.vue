<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, ArrowUpRight, ChartColumn, Contact, History, Receipt, Shirt, Users, Wallet } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes/admin';
import { ADMIN_RENTALS_PATH } from '@/lib/rentalManagement';
import { index as catalogIndex } from '@/routes/admin/catalog';
import { index as customersIndex } from '@/routes/admin/customers';
import { index as revenueReport } from '@/routes/admin/revenue-report';
import { index as paymentMethods } from '@/routes/admin/payment-methods';
import { index as usersIndex } from '@/routes/admin/users';
import { show as receiptTemplate } from '@/routes/admin/receipt-template';
import { dashboard as posDashboard } from '@/routes/pos';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }] } });

const groups = [
    { title: 'Pengelolaan usaha', items: [
        { title: 'Master Barang', text: 'Kelola jenis barang dan harga sewa untuk kasir.', icon: Shirt, href: catalogIndex() },
        { title: 'Pelanggan', text: 'Data dan riwayat pelanggan.', icon: Contact, href: customersIndex() },
        { title: 'Laporan Pendapatan', text: 'Lihat pencatatan pendapatan sewa.', icon: ChartColumn, href: revenueReport() },
        { title: 'Riwayat Transaksi', text: 'Lihat dan kelola transaksi penyewaan.', icon: History, href: ADMIN_RENTALS_PATH },
    ] },
    { title: 'Pengaturan', items: [
        { title: 'Manajemen Pengguna', text: 'Kelola akses pengguna.', icon: Users, href: usersIndex() },
        { title: 'Metode Pembayaran', text: 'Kelola pilihan pembayaran.', icon: Wallet, href: paymentMethods() },
        { title: 'Template Nota', text: 'Atur isi dan tampilan nota cetak.', icon: Receipt, href: receiptTemplate() },
    ] },
];
</script>

<template>
    <Head title="Admin Panel" />
    <div class="mx-auto w-full max-w-6xl space-y-7 p-4 sm:p-6 xl:p-8">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div><h1 class="font-semibold">Dashboard</h1><p class="mt-1 text-sm text-muted-foreground">Pengelolaan Sanggar Kesya.</p></div>
            <Button as-child><Link :href="posDashboard()" data-test="open-pos">Buka Kasir <ArrowRight class="size-4" /></Link></Button>
        </header>
        <div class="rounded-xl border border-border bg-secondary px-6 py-7 sm:px-8 sm:py-9">
            <h2 class="kesya-editorial text-3xl sm:text-4xl">Selamat datang di Sanggar Kesya.</h2>
            <p class="mt-3 max-w-xl text-sm leading-relaxed text-secondary-foreground">Kelola katalog, pelanggan, tarif penyewaan, dan laporan dari panel ini.</p>
        </div>
        <div class="grid items-start gap-6 xl:grid-cols-2">
            <section v-for="group in groups" :key="group.title" class="kesya-panel overflow-hidden">
                <h2 class="border-b px-5 py-4 font-semibold">{{ group.title }}</h2>
                <div class="divide-y">
                    <Link v-for="item in group.items" :key="item.title" :href="item.href" class="kesya-quick-link">
                        <span class="kesya-icon-tile"><component :is="item.icon" class="size-5" /></span>
                        <span class="min-w-0 flex-1"><span class="block font-medium">{{ item.title }}</span><span class="mt-1 block text-xs leading-relaxed text-muted-foreground sm:text-sm">{{ item.text }}</span></span>
                        <ArrowUpRight class="size-4 shrink-0 text-muted-foreground" />
                    </Link>
                </div>
            </section>
        </div>
    </div>
</template>
