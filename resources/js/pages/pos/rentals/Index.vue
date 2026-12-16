<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAutoFilter } from '@/composables/useAutoFilter';
import { create, index, show } from '@/routes/pos/rentals';
import { rupiah } from '@/lib/rentalPos';
import { statusLabel, type Pagination, type RentalSummary } from '@/lib/rentalManagement';
const props = defineProps<{ rows: Pagination<RentalSummary>; filters: { search: string; status: string } }>();
const filters = ref({ ...props.filters });
useAutoFilter(index().url, filters);
</script>
<template>
    <Head title="Riwayat Transaksi" />
    <main class="mx-auto max-w-7xl space-y-4">
        <header class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-xl font-semibold">Riwayat Transaksi</h1><p class="text-sm text-muted-foreground">Penyewaan aktif, selesai, dan dibatalkan. Pilih transaksi aktif untuk pengembalian.</p></div><Button as-child><Link :href="create()">Sewa Baru</Link></Button></header>
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="space-y-2"><Label for="search">Pencarian</Label><Input id="search" v-model="filters.search" maxlength="100" placeholder="Nama, nomor HP, referensi…" /></div>
            <div class="space-y-2"><Label for="status">Status</Label><select id="status" v-model="filters.status" class="h-10 w-full rounded-md border bg-background px-2 text-sm"><option value="">Semua</option><option value="active">Aktif</option><option value="completed">Selesai</option><option value="cancelled">Dibatalkan</option></select></div>
            <Button variant="ghost" class="self-end" @click="filters = { search: '', status: '' }">Reset filter</Button>
        </div>
        <div class="space-y-2 md:hidden"><Link v-for="r in rows.data" :key="r.ulid" :href="show({ rental: r.ulid })" class="block space-y-2 rounded-md border p-3 hover:bg-muted/50"><div class="flex justify-between gap-2"><strong class="break-words">{{ r.customer_snapshot.name }}</strong><span class="text-sm">{{ statusLabel(r.status) }}</span></div><p class="break-all text-xs text-muted-foreground">#{{ r.ulid }}</p><p class="text-sm">{{ r.pickup_date }} – {{ r.due_date }}</p><p class="font-medium">{{ rupiah(r.total_amount) }}</p></Link></div>
        <div v-if="rows.data.length" class="hidden overflow-x-auto rounded-md border md:block"><table class="w-full text-left text-sm"><thead class="bg-muted"><tr><th class="p-3">Transaksi</th><th class="p-3">Pelanggan</th><th class="p-3">Tanggal sewa</th><th class="p-3">Total awal/terkini</th><th class="p-3">Status</th><th class="p-3">Aksi</th></tr></thead><tbody><tr v-for="r in rows.data" :key="r.ulid" class="border-t"><td class="p-3 text-xs">{{ r.ulid }}</td><td class="p-3">{{ r.customer_snapshot.name }}<p class="text-xs text-muted-foreground">{{ r.customer_snapshot.phone }}</p></td><td class="p-3 whitespace-nowrap">{{ r.pickup_date }} – {{ r.due_date }}</td><td class="p-3">{{ rupiah(r.total_amount) }}</td><td class="p-3">{{ statusLabel(r.status) }}</td><td class="p-3"><Button as-child variant="outline" size="sm"><Link :href="show({ rental: r.ulid })">Detail</Link></Button></td></tr></tbody></table></div>
        <p v-if="!rows.data.length" class="rounded-md border p-6 text-center text-sm text-muted-foreground">Tidak ada transaksi ditemukan.</p>
        <footer class="flex flex-wrap items-center justify-between gap-2 text-sm"><span>{{ rows.total }} transaksi · Halaman {{ rows.current_page }}/{{ rows.last_page }}</span><div class="flex gap-2"><Button v-if="rows.prev_page_url" as-child variant="outline" size="sm"><Link :href="rows.prev_page_url">Sebelumnya</Link></Button><Button v-if="rows.next_page_url" as-child variant="outline" size="sm"><Link :href="rows.next_page_url">Berikutnya</Link></Button></div></footer>
    </main>
</template>
