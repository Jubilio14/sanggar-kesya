<script setup lang="ts">
import StickyFilter from '@/components/shared/StickyFilter.vue';
import { followRowDetail } from '@/lib/rowNavigation';
import type { PageMeta } from "@/lib/pagination";
import { statusOptions } from "@/lib/pagination";
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import FilterSelect from "@/components/shared/FilterSelect.vue";
import PageControls from "@/components/shared/PageControls.vue";
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import { ChevronRight, RotateCcw, Search, ShieldCheck, UserRound, UserRoundPlus, UsersRound } from "@lucide/vue";
import { getInitials } from "@/composables/useInitials";
import UserAccountDialog from "@/components/users/UserAccountDialog.vue";
import { toast } from "vue-sonner";
import { useAutoFilter } from "@/composables/useAutoFilter";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from "@/components/ui/dialog";
import InputError from "@/components/InputError.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { dashboard } from "@/routes/admin";
import { index, show, store } from "@/routes/admin/users";

defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Admin Panel", href: dashboard() },
            { title: "Manajemen Pengguna", href: index() },
        ],
    },
});

type Account = {
    ulid: string;
    created_at: string;
    name: string;
    username: string;
    is_active: boolean;
    is_superadmin: boolean;
};
type Pagination = PageMeta & {
    data: Account[];
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
const props = defineProps<{
    users: Pagination;
    filters: { search: string; status: string };
    account: Account | null;
    isSelf: boolean;
    histories: InstanceType<typeof UserAccountDialog>['$props']['histories'] | null;
}>();
const filters = ref({ ...props.filters });
const stopFilter = useAutoFilter(index().url, filters);
const creating = ref(false);
const filtering = computed(() => filters.value.search.trim() !== props.filters.search || filters.value.status !== props.filters.status);
const hasFilters = computed(() => Boolean(filters.value.search || filters.value.status));
const context = computed(() => ({ ...props.filters, page: props.users.current_page, per_page: props.users.per_page }));
const closing = ref(false);
function closeDetail() {
    if (closing.value) return;
    stopFilter();
    closing.value = true;
    router.get(index().url, context.value, { preserveScroll: true, replace: true, onFinish: () => { closing.value = false; } });
}
function detailHref(account: Account) {
    return show({ user: account.ulid }, { query: context.value });
}
const scrollKey = computed(() => JSON.stringify([props.users.current_page, props.users.per_page, props.filters.search, props.filters.status, props.users.data[0]?.ulid]));

const form = useForm({
    name: "",
    username: "",
    password: "",
    password_confirmation: "",
}).dontRemember("password", "password_confirmation");
function createAccount() {
    form.post(store({ query: context.value }).url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            creating.value = false;
        },
        onError: () => toast.error("Periksa kembali data akun."),
        onFinish: () => form.reset("password", "password_confirmation"),
    });
}
function closeForm() {
    form.reset();
    form.clearErrors();
    creating.value = false;
}
</script>

<template>
    <Head title="Manajemen Pengguna" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6 @container">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl">Manajemen Pengguna</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Kelola akun kasir dan Superadmin.
                </p>
            </div>
            <Button
                type="button"
                @click="
                    stopFilter();
                    creating = true;
                "
                v-if="!creating"
                ><UserRoundPlus class="size-4" aria-hidden="true" /> Tambah akun</Button
            >
        </div>
        <Dialog
            :open="creating && !account"
            @update:open="
                (open) => {
                    if (!open && !form.processing) closeForm();
                }
            "
            ><DialogContent
                class="max-h-[85dvh] overflow-y-auto"
                :show-close-button="!form.processing"
                ><DialogHeader
                    ><DialogTitle>Tambah akun kasir</DialogTitle
                    ><DialogDescription
                        >Akun baru aktif dengan akses kasir. Hak Superadmin
                        dapat diberikan setelah akun dibuat.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-3" @submit.prevent="createAccount">
                    <div class="grid gap-1">
                        <Label for="new-name" required>Nama</Label
                        ><Input
                            id="new-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            autocomplete="off"
                        /><InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-username" required>Username</Label
                        ><Input
                            id="new-username"
                            v-model="form.username"
                            required
                            minlength="3"
                            maxlength="50"
                            pattern="[a-zA-Z0-9][a-zA-Z0-9._\-]*"
                            autocomplete="off"
                        /><InputError :message="form.errors.username" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-password" required>Password</Label
                        ><Input
                            id="new-password"
                            v-model="form.password"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                        /><InputError :message="form.errors.password" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-confirmation" required
                            >Konfirmasi password</Label
                        ><Input
                            id="new-confirmation"
                            v-model="form.password_confirmation"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                        /><InputError
                            :message="form.errors.password_confirmation"
                        />
                    </div>
                    <div class="flex gap-2">
                        <Button
                            :disabled="
                                form.processing ||
                                form.password !== form.password_confirmation
                            "
                            >Simpan</Button
                        ><Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            @click="closeForm"
                            >Batal</Button
                        >
                    </div>
                    <p
                        v-if="
                            form.password_confirmation &&
                            form.password !== form.password_confirmation
                        "
                        class="text-sm text-destructive"
                    >
                        Konfirmasi password tidak cocok.
                    </p>
                </form>
            </DialogContent></Dialog
        >
        <StickyFilter>
            <div class="kesya-filter-bar flex flex-wrap items-end gap-3">
                <div class="min-w-0 flex-[1_1_14rem] space-y-1">
                    <Label for="search-users">Cari akun</Label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <Input id="search-users" v-model="filters.search" maxlength="100" placeholder="Nama atau username…" class="pl-9" />
                    </div>
                </div>
                <div class="min-w-0 flex-[1_1_9rem] space-y-1 @min-[34rem]:max-w-48">
                    <Label for="status-users">Status</Label>
                    <FilterSelect id="status-users" label="Status" v-model="filters.status" :options="statusOptions" />
                </div>
                <Button type="button" variant="outline" :disabled="!hasFilters" @click="filters = { search: '', status: '' }"><RotateCcw class="size-4" aria-hidden="true" /> Reset</Button>
            </div>
        </StickyFilter>

        <section aria-label="Daftar pengguna" class="min-w-0 overflow-hidden rounded-xl border bg-card">
            <ScrollRegion label="Daftar pengguna" :reset-key="scrollKey" viewport-class="max-h-[min(60dvh,38rem)]">
                <template v-if="users.data.length">
                    <div class="divide-y @min-[42rem]:hidden">
                        <Link v-for="item in users.data" :key="item.ulid" :href="detailHref(item)" preserve-scroll @click="stopFilter"
                            :aria-label="'Lihat detail ' + item.name"
                            class="group grid min-w-0 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 px-3 py-3.5 transition-colors hover:bg-muted/40 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ring">
                            <div class="grid size-10 place-items-center rounded-full bg-accent text-sm font-semibold text-primary" aria-hidden="true">{{ getInitials(item.name) }}</div>
                            <div class="min-w-0 space-y-1">
                                <p class="font-semibold [overflow-wrap:anywhere]">{{ item.name }}</p>
                                <p class="text-xs text-muted-foreground [overflow-wrap:anywhere]">@{{ item.username }}</p>
                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                    <span :class="item.is_superadmin ? 'text-primary' : 'text-muted-foreground'" class="inline-flex items-center gap-1 font-medium"><ShieldCheck v-if="item.is_superadmin" class="size-3.5" aria-hidden="true" /><UserRound v-else class="size-3.5" aria-hidden="true" />{{ item.is_superadmin ? 'Superadmin' : 'Kasir' }}</span>
                                    <span class="inline-flex items-center gap-1.5" :class="item.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'"><span class="size-1.5 rounded-full bg-current" aria-hidden="true" />{{ item.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </div>
                            </div>
                            <ChevronRight class="size-5 text-muted-foreground group-hover:text-primary" aria-hidden="true" />
                        </Link>
                    </div>
                    <table class="hidden w-full table-fixed border-separate border-spacing-0 text-left text-sm @min-[42rem]:table">
                        <caption class="sr-only">Daftar akun pengguna</caption>
                        <colgroup><col /><col class="w-[12rem]" /><col class="w-[9rem]" /><col class="w-14" /></colgroup>
                        <thead class="sticky top-0 z-[2] bg-muted">
                            <tr class="text-xs text-muted-foreground">
                                <th scope="col" class="border-b px-4 py-3 font-medium">Pengguna</th>
                                <th scope="col" class="border-b px-4 py-3 font-medium">Hak akses</th>
                                <th scope="col" class="border-b px-4 py-3 font-medium">Status</th>
                                <th scope="col" class="border-b"><span class="sr-only">Detail</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in users.data" :key="item.ulid" class="group cursor-pointer transition-colors hover:bg-muted/40 focus-within:bg-muted/40 [&:not(:last-child)>*]:border-b" @click="followRowDetail">
                                <th scope="row" class="bg-transparent! px-4 py-3.5 text-left font-normal text-foreground!">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <div class="grid size-10 shrink-0 place-items-center rounded-full bg-accent text-sm font-semibold text-primary" aria-hidden="true">{{ getInitials(item.name) }}</div>
                                        <div class="min-w-0">
                                            <p class="font-semibold [overflow-wrap:anywhere]">{{ item.name }}</p>
                                            <p class="mt-0.5 text-xs text-muted-foreground [overflow-wrap:anywhere]">@{{ item.username }}</p>
                                        </div>
                                    </div>
                                </th>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-xs font-medium" :class="item.is_superadmin ? 'border-primary/20 bg-accent/70 text-primary' : 'bg-background/50 text-muted-foreground'">
                                        <ShieldCheck v-if="item.is_superadmin" class="size-4" aria-hidden="true" /><UserRound v-else class="size-4" aria-hidden="true" />{{ item.is_superadmin ? 'Superadmin' : 'Kasir' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-xs font-medium" :class="item.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'"><span class="size-1.5 rounded-full bg-current" aria-hidden="true" />{{ item.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </td>
                                <td class="px-2 py-3 text-right">
                                    <Link data-row-detail :href="detailHref(item)" preserve-scroll @click="stopFilter" :aria-label="'Lihat detail ' + item.name"
                                        class="inline-flex size-10 items-center justify-center rounded-md text-muted-foreground hover:bg-accent group-hover:text-primary focus-visible:ring-2 focus-visible:ring-ring"><ChevronRight class="size-5" aria-hidden="true" /></Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </template>
                <div v-else class="flex flex-col items-center gap-3 px-4 py-12 text-center">
                    <UsersRound class="size-8 text-muted-foreground" aria-hidden="true" />
                    <p class="text-sm font-medium">{{ users.total > 0 ? 'Tidak ada akun pada halaman ini' : 'Tidak ada akun yang ditemukan' }}</p>
                    <Button v-if="hasFilters" type="button" variant="outline" @click="filters = { search: '', status: '' }">Reset filter</Button>
                </div>
            </ScrollRegion>
            <div class="border-t px-1">
                <PageControls :page="users" label="akun" :disabled="filtering" class="rounded-none! border-0! bg-transparent!" />
            </div>
        </section>
    </main>
    <UserAccountDialog v-if="account && histories" :key="account.ulid" :account="account" :is-self="isSelf" :histories="histories" :context="context" @close="closeDetail" />
</template>
