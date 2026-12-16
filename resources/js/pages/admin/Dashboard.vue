<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { dashboard } from "@/routes/admin";
import { index as catalogIndex } from "@/routes/admin/catalog";
import { index as customersIndex } from "@/routes/admin/customers";
import { index as revenueReport } from "@/routes/admin/revenue-report";
import { index as paymentMethods } from "@/routes/admin/payment-methods";
import { index as usersIndex } from "@/routes/admin/users";
import { show as receiptTemplate } from "@/routes/admin/receipt-template";
import { show as rentalSettings } from "@/routes/admin/rental-settings";
import { dashboard as posDashboard } from "@/routes/pos";

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Admin Panel", href: dashboard() }],
    },
});

const modules = [
    "Barang & Stok",
    "Customer",
    "Transaksi",
    "Laporan Pendapatan",
    "Manajemen Pengguna",
    "Pengaturan Penyewaan",
    "Template Nota",
    "Metode Pembayaran",
];
</script>

<template>
    <Head title="Admin Panel" />
    <div class="space-y-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Admin Panel</h1>
                <p class="text-sm text-muted-foreground">
                    Workspace pengelolaan usaha khusus Superadmin.
                </p>
            </div>
            <Link
                :href="posDashboard()"
                class="rounded border px-4 py-2 text-sm"
                data-test="open-pos"
                >Buka Kasir</Link
            >
        </div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <section
                v-for="module in modules"
                :key="module"
                class="rounded border p-4"
            >
                <h2 class="font-medium">{{ module }}</h2>
                <Link
                    v-if="module === 'Barang & Stok'"
                    :href="catalogIndex()"
                    class="mt-1 inline-block text-sm underline"
                    >Kelola barang</Link
                >
                <Link
                    v-else-if="module === 'Customer'"
                    :href="customersIndex()"
                    class="mt-1 inline-block text-sm underline"
                    >Kelola pelanggan</Link
                >
                <Link
                    v-else-if="module === 'Manajemen Pengguna'"
                    :href="usersIndex()"
                    class="mt-1 inline-block text-sm underline"
                    >Kelola pengguna</Link
                >
                <Link
                    v-else-if="module === 'Pengaturan Penyewaan'"
                    :href="rentalSettings()"
                    class="mt-1 inline-block text-sm underline"
                    >Kelola kebijakan penyewaan</Link
                >
                <Link v-else-if="module === 'Template Nota'" :href="receiptTemplate()" class="mt-1 inline-block text-sm underline">Kelola template nota</Link>
                <Link v-else-if="module === 'Metode Pembayaran'" :href="paymentMethods()" class="mt-1 inline-block text-sm underline">Kelola metode pembayaran</Link>
                <Link v-else-if="module === 'Laporan Pendapatan'" :href="revenueReport()" class="mt-1 inline-block text-sm underline">Lihat laporan</Link>
                <p v-else class="mt-1 text-sm text-muted-foreground">
                    Belum tersedia
                </p>
            </section>
        </div>
        <p class="text-xs text-muted-foreground">
            Tampilan sementara untuk pengembangan. Data bisnis belum
            ditampilkan.
        </p>
    </div>
</template>
