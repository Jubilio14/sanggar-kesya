<script setup lang="ts">
import type { PageMeta } from '@/lib/pagination';
import PageControls from '@/components/shared/PageControls.vue';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import PaymentMethodDialog from '@/components/payment-methods/PaymentMethodDialog.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { ChevronRight, Plus, Wallet } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes/admin';
import { index, show } from '@/routes/admin/payment-methods';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Metode Pembayaran', href: index() }] } });
type Method = { ulid: string; name: string; is_active: boolean; sort_order: number };
const props = defineProps<{ rows: PageMeta & { data: Method[]; prev_page_url: string | null; next_page_url: string | null }; active_count: number; method: (Method & { revision: number }) | null }>();
const creating = ref(false);
const closing = ref(false);
const context = computed(() => ({ page: props.rows.current_page, per_page: props.rows.per_page }));
const scrollKey = computed(() => JSON.stringify([props.rows.current_page, props.rows.per_page, props.rows.data.map(method => method.ulid)]));
const addButton = ref<HTMLButtonElement | null>(null);
let trigger: HTMLElement | null = null;
function add(event: MouseEvent) { trigger = event.currentTarget as HTMLElement; creating.value = true; }
function rememberTrigger(event: MouseEvent) { trigger = event.currentTarget as HTMLElement; }
function restoreFocus() {
    nextTick(() => {
        if (trigger?.isConnected) trigger.focus();
        else addButton.value?.focus();
        trigger = null;
    });
}
function close() {
    creating.value = false;
    if (props.method) {
        if (closing.value) return;
        closing.value = true;
        router.get(index().url, context.value, {
            preserveScroll: true, preserveState: true, replace: true,
            onFinish: () => { closing.value = false; },
        });
    } else restoreFocus();
}
watch(() => props.method?.ulid, (current, previous) => {
    if (!current && previous) restoreFocus();
});
</script>

<template>
    <Head title="Metode Pembayaran" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div><h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Metode Pembayaran</h1><p class="mt-1 text-sm text-muted-foreground">Kelola metode dan urutan tampil di kasir.</p></div>
            <button ref="addButton" type="button" class="inline-flex h-10 cursor-pointer items-center justify-center gap-2 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground outline-none transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:opacity-50" :disabled="rows.total >= 9999" @click="add"><Plus class="size-4" aria-hidden="true" /> Tambah metode</button>
        </header>

        <p v-if="active_count === 0" role="alert" class="rounded-lg border border-amber-500/40 bg-amber-500/5 p-3 text-sm">Tidak ada metode aktif. Aktifkan metode agar pembayaran dapat dicatat di kasir.</p>

        <section aria-label="Daftar metode pembayaran" class="min-w-0 overflow-hidden rounded-xl border bg-card">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b px-4 py-4">
                <p class="font-semibold tabular-nums">{{ rows.total }} metode pembayaran</p>
                <span class="inline-flex items-center gap-1.5 text-xs font-medium text-green-700 dark:text-green-400"><span class="size-1.5 rounded-full bg-current" aria-hidden="true" />{{ active_count }} aktif</span>
                <span class="text-xs text-muted-foreground">{{ rows.total - active_count }} nonaktif</span>
            </div>
            <ScrollRegion label="Daftar metode pembayaran" :reset-key="scrollKey" viewport-class="max-h-[min(60dvh,38rem)]">
                <template v-if="rows.data.length">
                    <div class="sticky top-0 z-[2] grid grid-cols-[2.6rem_minmax(0,1fr)_auto_1.25rem] items-center gap-2 border-b bg-muted px-3 py-3 text-xs font-medium text-muted-foreground sm:grid-cols-[5rem_minmax(0,1fr)_9rem_1.25rem] sm:gap-3 sm:px-5">
                        <span>Urutan</span><span>Metode pembayaran</span><span>Status</span><span class="sr-only">Detail</span>
                    </div>
                    <div class="divide-y">
                        <Link v-for="item in rows.data" :key="item.ulid" :href="show(item.ulid, { query: context })" preserve-scroll preserve-state :aria-label="'Lihat detail ' + item.name" @click="rememberTrigger"
                            class="group grid min-w-0 grid-cols-[2.6rem_minmax(0,1fr)_auto_1.25rem] items-center gap-2 px-3 py-3.5 text-sm transition-colors hover:bg-muted/40 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ring sm:grid-cols-[5rem_minmax(0,1fr)_9rem_1.25rem] sm:gap-3 sm:px-5">
                            <span class="grid size-9 place-items-center rounded-md border bg-background font-semibold tabular-nums text-muted-foreground">{{ item.sort_order }}</span>
                            <span class="min-w-0 font-semibold [overflow-wrap:anywhere]">{{ item.name }}</span>
                            <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-xs font-medium" :class="item.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'"><span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />{{ item.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            <ChevronRight class="size-5 text-muted-foreground group-hover:text-primary" aria-hidden="true" />
                        </Link>
                    </div>
                </template>
                <div v-else class="flex flex-col items-center gap-3 px-4 py-12 text-center"><Wallet class="size-8 text-muted-foreground" aria-hidden="true" /><p class="text-sm font-medium">{{ rows.total ? 'Tidak ada metode pada halaman ini' : 'Belum ada metode pembayaran' }}</p><Button v-if="!rows.total" type="button" variant="outline" @click="add">Tambah metode</Button></div>
            </ScrollRegion>
            <div class="border-t px-1"><PageControls :page="rows" label="metode" :disabled="!!method || creating" class="rounded-none! border-0! bg-transparent!" /></div>
        </section>
    </main>
    <PaymentMethodDialog v-if="creating || method" :key="method?.ulid ?? 'create'" :method="method" :total="rows.total" :per-page="rows.per_page" @close="close" />
</template>
