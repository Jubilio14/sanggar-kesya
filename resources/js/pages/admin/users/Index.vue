<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes/admin';
import { index, show, store } from '@/routes/admin/users';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Manajemen Pengguna', href: index() }] } });

type Account = { ulid: string; name: string; username: string; is_active: boolean; is_superadmin: boolean };
type Pagination = { data: Account[]; total: number; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
const props = defineProps<{ users: Pagination; filters: { search: string; status: string } }>();
const search = ref(props.filters.search);
const status = ref(props.filters.status);
const creating = ref(false);
const form = useForm({ name: '', username: '', password: '', password_confirmation: '' }).dontRemember('password', 'password_confirmation');
watch(() => props.filters, (filters) => { search.value = filters.search; status.value = filters.status; });

function filter() {
    router.get(index().url, { search: search.value.trim(), status: status.value }, { preserveState: true, replace: true });
}
function createAccount() {
    form.post(store().url, { onSuccess: () => form.reset(), onFinish: () => form.reset('password', 'password_confirmation') });
}
function closeForm() {
    form.reset();
    form.clearErrors();
    creating.value = false;
}
</script>

<template>
    <Head title="Manajemen Pengguna" />
    <main class="space-y-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h1 class="text-xl font-semibold">Manajemen Pengguna</h1><p class="text-sm text-muted-foreground">Kelola akun kasir dan Superadmin.</p></div>
            <Button type="button" @click="creating = true" v-if="!creating">Tambah akun</Button>
        </div>
        <section v-if="creating" class="max-w-xl space-y-4 rounded border p-4">
            <h2 class="font-semibold">Tambah akun kasir</h2>
            <p class="text-sm text-muted-foreground">Akun baru aktif dengan akses kasir. Hak Superadmin dapat diberikan setelah akun dibuat.</p>
            <form class="space-y-3" @submit.prevent="createAccount">
                <div class="grid gap-1"><Label for="new-name">Nama</Label><Input id="new-name" v-model="form.name" required maxlength="255" autocomplete="off" /><InputError :message="form.errors.name" /></div>
                <div class="grid gap-1"><Label for="new-username">Username</Label><Input id="new-username" v-model="form.username" required minlength="3" maxlength="50" pattern="[a-zA-Z0-9][a-zA-Z0-9._\-]*" autocomplete="off" /><InputError :message="form.errors.username" /></div>
                <div class="grid gap-1"><Label for="new-password">Password</Label><Input id="new-password" v-model="form.password" type="password" required minlength="8" autocomplete="new-password" /><InputError :message="form.errors.password" /></div>
                <div class="grid gap-1"><Label for="new-confirmation">Konfirmasi password</Label><Input id="new-confirmation" v-model="form.password_confirmation" type="password" required minlength="8" autocomplete="new-password" /><InputError :message="form.errors.password_confirmation" /></div>
                <div class="flex gap-2"><Button :disabled="form.processing || form.password !== form.password_confirmation">Simpan</Button><Button type="button" variant="outline" :disabled="form.processing" @click="closeForm">Batal</Button></div>
                <p v-if="form.password_confirmation && form.password !== form.password_confirmation" class="text-sm text-destructive">Konfirmasi password tidak cocok.</p>
            </form>
        </section>
        <form class="flex flex-wrap items-end gap-2" @submit.prevent="filter">
            <div class="grid min-w-48 flex-1 gap-1"><Label for="search-users">Cari akun</Label><Input id="search-users" v-model="search" maxlength="100" placeholder="Nama atau username" /></div>
            <div class="grid gap-1"><Label for="status-users">Status</Label><select id="status-users" v-model="status" class="h-9 rounded-md border bg-background px-3 text-sm"><option value="">Semua</option><option value="active">Aktif</option><option value="inactive">Nonaktif</option></select></div>
            <Button type="submit" variant="outline">Cari</Button>
            <Button type="button" variant="ghost" @click="search = ''; status = ''; filter()">Reset</Button>
        </form>
        <div class="overflow-x-auto rounded border">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted"><tr><th class="p-3">Nama</th><th class="p-3">Username</th><th class="p-3">Akses</th><th class="p-3">Status</th><th class="p-3">Aksi</th></tr></thead>
                <tbody>
                    <tr v-for="account in users.data" :key="account.ulid" class="border-t"><td class="p-3 break-words">{{ account.name }}</td><td class="p-3 break-words">{{ account.username }}</td><td class="p-3">{{ account.is_superadmin ? 'Superadmin' : 'Kasir' }}</td><td class="p-3">{{ account.is_active ? 'Aktif' : 'Nonaktif' }}</td><td class="p-3"><Link :href="show({ user: account.ulid })" class="underline">Detail</Link></td></tr>
                    <tr v-if="!users.data.length"><td colspan="5" class="p-6 text-center text-muted-foreground">Tidak ada akun yang ditemukan.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <span>{{ users.total }} akun · Halaman {{ users.current_page }} / {{ users.last_page }}</span>
            <div class="flex gap-3"><Link v-if="users.prev_page_url" :href="users.prev_page_url" class="underline">Sebelumnya</Link><Link v-if="users.next_page_url" :href="users.next_page_url" class="underline">Berikutnya</Link></div>
        </div>
    </main>
</template>
