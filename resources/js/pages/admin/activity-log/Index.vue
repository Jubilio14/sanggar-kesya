<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Activity, ChevronDown, Download, LogIn, LogOut, PackageCheck, ReceiptText, RefreshCw, RotateCcw, Search, Settings, UserRound, Wallet } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import FilterSelect from '@/components/shared/FilterSelect.vue';
import PageControls from '@/components/shared/PageControls.vue';
import type { Pagination } from '@/lib/rentalManagement';

const path = '/admin/activity-log';
defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: '/admin' }, { title: 'Log Aktivitas', href: '/admin/activity-log' }] } });

type Filters = { search: string; type: string; user: string; from: string; to: string };
type EventRow = {
    key: string; source: string; action: string; category: string;
    actor_name: string; actor_username: string; label: string; subject: string;
    reason: string | null; date: string; time: string; occurred_at: string; detail_url: string | null;
};
const defaults: Filters = { search: '', type: '', user: '', from: '', to: '' };
const props = defineProps<{
    filters: Filters;
    types: { value: string; label: string }[];
    users: { ulid: string; name: string; username: string; is_active: boolean }[];
    rows: Pagination<EventRow>;
    export_url: string;
    errors?: Record<string, string>;
}>();

const draft = ref<Filters>({ ...props.filters });
const loading = ref(false);
watch(() => props.filters, filters => { draft.value = { ...filters }; });
const users = computed(() => [
    { value: '', label: 'Semua pengguna' },
    { value: 'system', label: 'Sistem' },
    ...props.users.map(user => ({
        value: user.ulid,
        label: user.name + ' (' + user.username + ')' + (user.is_active ? '' : ' · Nonaktif'),
    })),
]);
const dirty = computed(() => Object.keys(defaults).some(key => draft.value[key as keyof Filters] !== props.filters[key as keyof Filters]));
const filtered = computed(() => Object.values(draft.value).some(Boolean) || Object.values(props.filters).some(Boolean));
const dateError = computed(() => draft.value.from && draft.value.to && draft.value.from > draft.value.to ? 'Tanggal akhir tidak boleh sebelum tanggal awal.' : '');
const serverError = computed(() => props.errors?.search || props.errors?.type || props.errors?.user || props.errors?.from || props.errors?.to || '');
const groups = computed(() => {
    const days = new Map<string, EventRow[]>();
    for (const event of props.rows.data) {
        const list = days.get(event.date) ?? [];
        list.push(event);
        days.set(event.date, list);
    }
    return [...days].map(([date, events]) => ({ date, events }));
});
const dateFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'full', timeZone: 'UTC' });
const dayLabel = (date: string) => dateFormat.format(new Date(date + 'T00:00:00Z'));

function eventIcon(event: EventRow) {
    if (event.action === 'login') return LogIn;
    if (event.action === 'logout') return LogOut;
    if (event.action === 'returned') return PackageCheck;
    if (event.action === 'settled') return Wallet;
    if (event.source === 'rental') return ReceiptText;
    if (event.source === 'user' || event.source === 'customer') return UserRound;
    if (event.source === 'setting' || event.source === 'receipt') return Settings;
    return Activity;
}
function visit(filters: Filters, page = 1, perPage = props.rows.per_page) {
    if (loading.value) return;
    loading.value = true;
    router.get(path, { ...filters, page, per_page: perPage }, {
        preserveState: true, preserveScroll: true, replace: true,
        onFinish: () => { loading.value = false; },
    });
}
function apply() {
    if (!dateError.value) visit({ ...draft.value });
}
function reset() {
    draft.value = { ...defaults };
    visit({ ...defaults });
}
function go(page: number, perPage: number) {
    visit(props.filters, page, perPage);
}
</script>

<template>
    <Head title="Log Aktivitas" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Log Aktivitas</h1>
                <p class="mt-1 text-sm text-muted-foreground">Pantau aktivitas pengguna dan perubahan data yang tercatat (WIB).</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button type="button" variant="outline" :disabled="loading || dirty" @click="visit(props.filters, rows.current_page)">
                    <RefreshCw :class="['size-4', loading && 'animate-spin']" /> Muat ulang
                </Button>
                <Button v-if="!loading && !dirty" variant="outline" as-child>
                    <a :href="export_url"><Download class="size-4" /> Export CSV</a>
                </Button>
                <Button v-else variant="outline" disabled><Download class="size-4" /> Export CSV</Button>
            </div>
        </header>

        <form class="space-y-3 rounded-xl border bg-card p-3.5 sm:p-4" @submit.prevent="apply">
            <div class="grid min-w-0 gap-3 sm:grid-cols-2 2xl:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,.85fr)_minmax(0,.85fr)]">
                <div class="min-w-0 space-y-1.5 sm:col-span-2 2xl:col-span-1">
                    <Label for="activity-search">Pencarian</Label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input id="activity-search" v-model="draft.search" class="pl-9" maxlength="160" placeholder="Aktivitas, pengguna, no. nota…" />
                    </div>
                </div>
                <div class="min-w-0 space-y-1.5">
                    <Label for="activity-type">Aktivitas</Label>
                    <FilterSelect id="activity-type" v-model="draft.type" label="Aktivitas" :options="types" />
                </div>
                <div class="min-w-0 space-y-1.5">
                    <Label for="activity-user">Pengguna</Label>
                    <FilterSelect id="activity-user" v-model="draft.user" label="Pengguna" :options="users" />
                </div>
                <div class="min-w-0 space-y-1.5">
                    <Label for="activity-from">Dari tanggal</Label>
                    <Input id="activity-from" v-model="draft.from" type="date" />
                </div>
                <div class="min-w-0 space-y-1.5">
                    <Label for="activity-to">Sampai tanggal</Label>
                    <Input id="activity-to" v-model="draft.to" type="date" />
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <p v-if="dateError || serverError" role="alert" class="mr-auto text-sm text-destructive">{{ dateError || serverError }}</p>
                <Button type="button" variant="outline" :disabled="!filtered || loading" @click="reset"><RotateCcw class="size-4" /> Reset</Button>
                <Button type="submit" :disabled="loading || !!dateError">{{ loading ? 'Memuat…' : 'Terapkan' }}</Button>
            </div>
        </form>

        <section class="overflow-hidden rounded-xl border bg-card" :aria-busy="loading">
            <div class="flex items-center justify-between border-b px-4 py-3.5 sm:px-5">
                <h2 class="font-semibold">{{ rows.total }} aktivitas</h2>
                <span class="text-xs text-muted-foreground">Terbaru</span>
            </div>
            <div v-if="!groups.length" class="flex flex-col items-center gap-2 px-5 py-12 text-center">
                <span class="kesya-icon-tile"><Activity class="size-5" /></span>
                <p class="font-medium">Tidak ada aktivitas</p>
                <p class="text-sm text-muted-foreground">Coba ubah atau reset filter.</p>
            </div>
            <div v-for="group in groups" :key="group.date" class="border-b px-4 pt-4 pb-3 last:border-b-0 sm:px-6 sm:pt-5">
                <h3 class="mb-3 text-sm font-semibold text-muted-foreground">{{ dayLabel(group.date) }}</h3>
                <ol class="space-y-1 border-l border-border ml-4">
                    <li v-for="event in group.events" :key="event.key" class="relative min-w-0 pl-7 sm:pl-8">
                        <span class="absolute -left-[17px] top-2.5 grid size-8 place-items-center rounded-full border-2 border-card bg-accent text-accent-foreground ring-1 ring-border">
                            <component :is="eventIcon(event)" class="size-4" />
                        </span>
                        <details class="group rounded-lg py-1">
                            <summary class="flex min-w-0 cursor-pointer list-none items-start justify-between gap-3 rounded-lg px-2 py-2.5 hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-details-marker]:hidden">
                                <div class="min-w-0 space-y-1">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                        <time :datetime="event.date + 'T' + event.time + '+07:00'" class="text-xs tabular-nums text-muted-foreground">{{ event.time.slice(0, 5) }} WIB</time>
                                        <span class="text-xs text-muted-foreground">{{ event.category }}</span>
                                    </div>
                                    <p class="break-words text-sm leading-relaxed">
                                        <strong class="font-semibold">{{ event.actor_name }}</strong>
                                        <span> · {{ event.label }}</span>
                                        <span v-if="event.subject" class="font-medium text-primary"> — {{ event.subject }}</span>
                                    </p>
                                </div>
                                <ChevronDown class="mt-1 size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180" />
                            </summary>
                            <div class="mx-2 mb-2 rounded-lg bg-muted/60 p-3 text-sm">
                                <dl class="grid min-w-0 gap-3 sm:grid-cols-2">
                                    <div><dt class="text-xs text-muted-foreground">Waktu lengkap</dt><dd class="mt-0.5">{{ dayLabel(event.date) }}, {{ event.time }} WIB</dd></div>
                                    <div v-if="event.actor_username"><dt class="text-xs text-muted-foreground">Username</dt><dd class="mt-0.5 break-all">{{ event.actor_username }}</dd></div>
                                    <div v-if="event.reason" class="sm:col-span-2"><dt class="text-xs text-muted-foreground">Catatan</dt><dd class="mt-0.5 whitespace-pre-wrap break-words">{{ event.reason }}</dd></div>
                                </dl>
                                <Link v-if="event.detail_url" :href="event.detail_url" class="mt-3 inline-block font-medium text-primary underline-offset-4 hover:underline">Lihat detail transaksi</Link>
                            </div>
                        </details>
                    </li>
                </ol>
            </div>
        </section>
        <PageControls :page="rows" label="aktivitas" local :disabled="loading || dirty" @change="go" />
    </main>
</template>
