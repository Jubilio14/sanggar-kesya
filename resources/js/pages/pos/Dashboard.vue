<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { show as printerSettings } from '@/routes/pos/printer';
import { index as monitoringIndex } from '@/routes/pos/monitoring';
import { create as createRental, index as rentalIndex } from '@/routes/pos/rentals';

const modules = [
    { title: 'Sewa Baru', description: 'Buat transaksi penyewaan barang.' },
    { title: 'Pengembalian', description: 'Periksa dan konfirmasi barang yang kembali.' },
    { title: 'Monitoring', description: 'Pantau penyewaan aktif dan jatuh tempo.' },
    { title: 'Printer', description: 'Atur printer perangkat dan test print.' },
    { title: 'Riwayat Transaksi', description: 'Lihat transaksi dan cetak ulang nota.' },
];
</script>

<template>
    <Head title="Kasir" />
    <div class="space-y-5">
        <div>
            <h1 class="text-xl font-semibold">Beranda Kasir</h1>
            <p class="text-sm text-muted-foreground">Workspace operasional persewaan dan pengembalian.</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <section v-for="module in modules" :key="module.title" class="rounded border p-4">
                <h2 class="font-medium">{{ module.title }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ module.description }}</p>
                <Link v-if="module.title === 'Sewa Baru'" :href="createRental()" class="mt-3 inline-block rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground" data-test="open-rental-create">Sewa Baru</Link>
                <Link v-else-if="module.title === 'Pengembalian'" :href="rentalIndex({ query: { status: 'active' } })" class="mt-3 inline-block rounded-md border px-4 py-2 text-sm">Pengembalian barang</Link>
                <Link v-else-if="module.title === 'Monitoring'" :href="monitoringIndex()" class="mt-3 inline-block rounded-md border px-4 py-2 text-sm">Buka monitoring</Link>
                <Link v-else-if="module.title === 'Riwayat Transaksi'" :href="rentalIndex()" class="mt-3 inline-block rounded-md border px-4 py-2 text-sm">Lihat transaksi</Link>
                <a v-else-if="module.title === 'Printer'" :href="printerSettings().url" class="mt-3 inline-block rounded-md border px-4 py-2 text-sm">Pengaturan printer</a>
                <p v-else class="mt-3 text-xs text-muted-foreground">Belum tersedia</p>
            </section>
        </div>
        <p class="text-xs text-muted-foreground">Tampilan operasional sementara.</p>
    </div>
</template>
