<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import CustomerFormDialog from '@/components/customers/CustomerFormDialog.vue';
import { useAutoFilter } from '@/composables/useAutoFilter';
import { dashboard } from '@/routes/admin';
import { index, show } from '@/routes/admin/customers';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Customer', href: index() }] } });
type Customer = { ulid: string; name: string; phone: string; address: string | null; notes: string | null; is_active: boolean };
const props = defineProps<{
    rows: { data: Customer[]; total: number; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
    filters: { search: string; status: string };
}>();
const filters = ref({ ...props.filters });
const stopFilter = useAutoFilter(index().url, filters);
const open = ref(false);
function add() {
    stopFilter();
    open.value = true;
}
</script>

<template>
    <Head title="Customer" />
    <main class="min-w-0 space-y-4 p-4 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Customer</h1>
                <p class="text-sm text-muted-foreground">Kelola data pelanggan persewaan.</p>
            </div>
            <Button class="w-full sm:w-auto" @click="add">Tambah pelanggan</Button>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div class="grid gap-2">
                <Label for="customer-search">Pencarian</Label>
                <Input id="customer-search" v-model="filters.search" maxlength="100" placeholder="Nama atau nomor HP…" />
            </div>
            <div class="grid gap-2">
                <Label for="customer-filter-status">Status</Label>
                <select id="customer-filter-status" v-model="filters.status" class="h-10 w-full cursor-pointer rounded-md border bg-background px-2 text-sm">
                    <option value="">Semua</option><option value="active">Aktif</option><option value="inactive">Nonaktif</option>
                </select>
            </div>
            <Button class="self-end" variant="ghost" @click="filters = { search: '', status: '' }">Reset filter</Button>
        </div>
        <div class="space-y-3 md:hidden">
            <Link v-for="item in rows.data" :key="item.ulid" :href="show({ customer: item.ulid })" class="block cursor-pointer space-y-2 rounded-lg border p-4 hover:bg-muted/50 focus-visible:outline-2">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="min-w-0 break-words font-medium">{{ item.name }}</h2>
                    <span class="shrink-0 text-sm text-muted-foreground">{{ item.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                </div>
                <p class="break-words text-sm">{{ item.phone }}</p>
                <p v-if="item.address" class="break-words text-sm text-muted-foreground">{{ item.address }}</p>
                <span class="text-sm underline">Lihat detail</span>
            </Link>
        </div>
        <div v-if="rows.data.length" class="hidden overflow-x-auto rounded-md border md:block">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted"><tr><th class="p-3">Nama</th><th class="p-3">Nomor HP</th><th class="p-3">Alamat</th><th class="p-3">Status</th><th class="p-3">Aksi</th></tr></thead>
                <tbody>
                    <tr v-for="item in rows.data" :key="item.ulid" class="border-t hover:bg-muted/40">
                        <td class="max-w-48 break-words p-3 font-medium">{{ item.name }}</td>
                        <td class="whitespace-nowrap p-3">{{ item.phone }}</td>
                        <td class="max-w-56 break-words p-3">{{ item.address || '—' }}</td>
                        <td class="p-3">{{ item.is_active ? 'Aktif' : 'Nonaktif' }}</td>
                        <td class="p-3"><Button as-child variant="outline" size="sm"><Link :href="show({ customer: item.ulid })">Detail</Link></Button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="!rows.data.length" class="rounded-md border p-6 text-center text-sm text-muted-foreground">Tidak ada pelanggan yang ditemukan.</p>
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <span>{{ rows.total }} pelanggan · Halaman {{ rows.current_page }} / {{ rows.last_page }}</span>
            <div class="flex gap-2">
                <Button v-if="rows.prev_page_url" as-child variant="outline" size="sm"><Link :href="rows.prev_page_url">Sebelumnya</Link></Button>
                <Button v-if="rows.next_page_url" as-child variant="outline" size="sm"><Link :href="rows.next_page_url">Berikutnya</Link></Button>
            </div>
        </div>
    </main>
    <CustomerFormDialog v-model:open="open" />
</template>
