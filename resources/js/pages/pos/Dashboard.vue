<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

const modules = [
    { title: 'Sewa Baru', description: 'Buat transaksi penyewaan barang.' },
    { title: 'Pengembalian', description: 'Periksa dan konfirmasi barang yang kembali.' },
    { title: 'Monitoring', description: 'Pantau penyewaan aktif dan jatuh tempo.' },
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
                <p class="mt-3 text-xs text-muted-foreground">Belum tersedia</p>
            </section>
        </div>
        <p class="text-xs text-muted-foreground">Tampilan sementara untuk pengembangan. Belum ada transaksi atau data stok.</p>
    </div>
</template>
