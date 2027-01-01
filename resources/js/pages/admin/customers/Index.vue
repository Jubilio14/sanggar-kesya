<script setup lang="ts">
import StickyFilter from '@/components/shared/StickyFilter.vue';
import { followRowDetail } from '@/lib/rowNavigation';
import type { PageMeta } from '@/lib/pagination';
import { statusOptions } from '@/lib/pagination';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import FilterSelect from '@/components/shared/FilterSelect.vue';
import PageControls from '@/components/shared/PageControls.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, RotateCcw, Search, UserRound, UserRoundPlus, UsersRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import CustomerFormDialog from '@/components/customers/CustomerFormDialog.vue';
import { useAutoFilter } from '@/composables/useAutoFilter';
import { getInitials } from '@/composables/useInitials';
import { dashboard } from '@/routes/admin';
import { index, show } from '@/routes/admin/customers';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Pelanggan', href: index() }] } });
import { institutionLabel, type Affiliation } from '@/lib/rentalPos';
type Customer = Affiliation & { ulid: string; name: string; phone: string; address: string | null; notes: string | null; is_active: boolean };
const props = defineProps<{
    rows: PageMeta & { data: Customer[]; total: number; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
    filters: { search: string; status: string };
}>();
const filters = ref({ ...props.filters });
const hasFilters = computed(() => Boolean(filters.value.search || filters.value.status));
const filtering = computed(() => filters.value.search.trim() !== props.filters.search || filters.value.status !== props.filters.status);
const scrollKey = computed(() => JSON.stringify([
    props.rows.current_page, props.rows.per_page, props.filters.search, props.filters.status, props.rows.data[0]?.ulid,
]));
const stopFilter = useAutoFilter(index().url, filters);
const open = ref(false);
function add() {
    stopFilter();
    open.value = true;
}
function resetFilters() {
    filters.value = { search: '', status: '' };
}
</script>

<template>
    <Head title="Pelanggan" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6 @container">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Pelanggan</h1>
                <p class="mt-1 text-sm text-muted-foreground">Kelola data pelanggan persewaan.</p>
            </div>
            <Button type="button" @click="add">
                <UserRoundPlus class="size-4" aria-hidden="true" /> Tambah pelanggan
            </Button>
        </header>

        <StickyFilter>
        <div class="kesya-filter-bar">
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-0 flex-[1_1_14rem] space-y-1">
                    <Label for="customer-search">Pencarian</Label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <Input id="customer-search" v-model="filters.search" maxlength="100" placeholder="Nama, nomor HP, instansi…" class="pl-9" />
                    </div>
                </div>
                <div class="min-w-0 flex-[1_1_9rem] space-y-1 @min-[34rem]:max-w-48">
                    <Label for="customer-filter-status">Status</Label>
                    <FilterSelect id="customer-filter-status" v-model="filters.status" label="Status" :options="statusOptions" />
                </div>
                <Button type="button" variant="outline" :disabled="!hasFilters" @click="resetFilters">
                    <RotateCcw class="size-4" aria-hidden="true" /> Reset
                </Button>
            </div>
        </div>
        </StickyFilter>

        <section aria-label="Daftar pelanggan" class="min-w-0 overflow-hidden rounded-xl border bg-card">
            <ScrollRegion label="Daftar pelanggan" :reset-key="scrollKey" viewport-class="max-h-[min(60dvh,38rem)]">
                <template v-if="rows.data.length">
                    <!-- Compact, entirely navigable rows when the actual content area is narrow. -->
                    <div class="divide-y @min-[48rem]:hidden">
                        <Link v-for="item in rows.data" :key="item.ulid" :href="show({ customer: item.ulid })"
                            :aria-label="'Lihat detail pelanggan ' + item.name"
                            class="group grid min-w-0 grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-3 px-3 py-3.5 transition-colors hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ring sm:px-4">
                            <div class="grid size-10 shrink-0 place-items-center rounded-full bg-accent text-sm font-semibold text-accent-foreground" aria-hidden="true">
                                <span v-if="getInitials(item.name)">{{ getInitials(item.name) }}</span>
                                <UserRound v-else class="size-5" />
                            </div>
                            <div class="min-w-0 space-y-1">
                                <h2 class="text-sm font-semibold [overflow-wrap:anywhere]">{{ item.name }}</h2>
                                <p class="text-sm tabular-nums [overflow-wrap:anywhere]">{{ item.phone }}</p><p v-if="institutionLabel(item)" class="text-xs text-muted-foreground">{{ institutionLabel(item) }}</p>
                                <p v-if="item.address" class="line-clamp-2 text-xs text-muted-foreground [overflow-wrap:anywhere]">{{ item.address }}</p>
                                <span class="inline-flex items-center gap-1.5 text-xs font-medium"
                                    :class="item.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'">
                                    <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />
                                    {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>
                            <ChevronRight class="mt-2.5 size-5 text-muted-foreground group-hover:text-primary" aria-hidden="true" />
                        </Link>
                    </div>

                    <!-- Column widths do not depend on the length of the first customer's data. -->
                    <table class="hidden w-full table-fixed border-separate border-spacing-0 text-left text-sm @min-[48rem]:table">
                        <caption class="sr-only">Daftar pelanggan persewaan</caption>
                        <colgroup>
                            <col class="w-[29%]" />
                            <col class="w-[21%]" />
                            <col />
                            <col class="w-[7.5rem]" />
                            <col class="w-[8.5rem]" />
                        </colgroup>
                        <thead class="sticky top-0 z-[2] bg-muted">
                            <tr class="text-xs font-medium text-muted-foreground">
                                <th scope="col" class="border-b px-4 py-3 font-medium">Nama pelanggan</th>
                                <th scope="col" class="border-b px-4 py-3 font-medium">Nomor HP</th>
                                <th scope="col" class="border-b px-4 py-3 font-medium">Alamat</th>
                                <th scope="col" class="border-b px-4 py-3 font-medium">Status</th>
                                <th scope="col" class="border-b px-4 py-3 text-right font-medium">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in rows.data" :key="item.ulid" class="group cursor-pointer transition-colors hover:bg-muted/40 focus-within:bg-muted/40 [&:not(:last-child)>*]:border-b" @click="followRowDetail">
                                <th scope="row" class="bg-transparent! px-4 py-3 text-left font-medium text-foreground!">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <div class="grid size-10 shrink-0 place-items-center rounded-full bg-accent text-sm font-semibold text-accent-foreground" aria-hidden="true">
                                            <span v-if="getInitials(item.name)">{{ getInitials(item.name) }}</span>
                                            <UserRound v-else class="size-5" />
                                        </div>
                                        <span class="min-w-0 font-semibold [overflow-wrap:anywhere]">{{ item.name }}</span>
                                    </div>
                                </th>
                                <td class="px-4 py-3 tabular-nums [overflow-wrap:anywhere]">{{ item.phone }}<p v-if="institutionLabel(item)" class="text-xs text-muted-foreground">{{ institutionLabel(item) }}</p></td>
                                <td class="px-4 py-3 text-muted-foreground">
                                    <span class="line-clamp-2 [overflow-wrap:anywhere]" :title="item.address ?? undefined">{{ item.address || '—' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-xs font-medium"
                                        :class="item.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'">
                                        <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />
                                        {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link data-row-detail :href="show({ customer: item.ulid })" :aria-label="'Lihat detail pelanggan ' + item.name"
                                        class="inline-flex min-h-10 items-center justify-end gap-1.5 whitespace-nowrap rounded-sm text-sm font-medium text-primary outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring">
                                        Lihat detail <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </template>

                <div v-else class="flex flex-col items-center justify-center gap-3 px-4 py-12 text-center">
                    <div class="grid size-14 place-items-center rounded-lg bg-accent/60 text-primary">
                        <UsersRound class="size-7" aria-hidden="true" />
                    </div>
                    <div>
                        <p class="font-medium">{{ rows.total > 0 ? 'Tidak ada pelanggan pada halaman ini' : hasFilters ? 'Tidak ada pelanggan yang cocok' : 'Belum ada pelanggan' }}</p>
                        <p class="mt-1 text-sm text-muted-foreground">{{ rows.total > 0 ? 'Gunakan navigasi halaman untuk melihat pelanggan.' : hasFilters ? 'Coba nama, nomor HP, atau status lain.' : 'Tambahkan pelanggan untuk digunakan saat transaksi sewa.' }}</p>
                    </div>
                    <Button v-if="hasFilters" type="button" variant="outline" @click="resetFilters">Reset filter</Button>
                    <Button v-else-if="rows.total === 0" type="button" variant="outline" @click="add"><UserRoundPlus class="size-4" aria-hidden="true" /> Tambah pelanggan</Button>
                </div>
            </ScrollRegion>
            <div class="border-t px-1">
                <PageControls :page="rows" label="pelanggan" :disabled="filtering" class="rounded-none! border-0! bg-transparent!" />
            </div>
        </section>
    </main>
    <CustomerFormDialog v-model:open="open" />
</template>
