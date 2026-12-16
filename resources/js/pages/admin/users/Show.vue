<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import { toast } from "vue-sonner";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from "@/components/ui/dialog";
import InputError from "@/components/InputError.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { dashboard } from "@/routes/admin";
import { access, index, password, update } from "@/routes/admin/users";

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
    name: string;
    username: string;
    is_active: boolean;
    is_superadmin: boolean;
    created_at: string;
};
type Snapshot = Partial<
    Pick<Account, "ulid" | "name" | "username" | "is_active" | "is_superadmin">
>;
type History = {
    id: number;
    action: string;
    actor: { name: string; username: string } | null;
    actor_is_historical: boolean;
    before: Snapshot | null;
    after: Snapshot | null;
    created_at: string;
};
const props = defineProps<{
    account: Account;
    isSelf: boolean;
    histories: {
        data: History[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
const identity = useForm({
    name: props.account.name,
    username: props.account.username,
});
const privileges = useForm({
    is_active: props.account.is_active,
    is_superadmin: props.account.is_superadmin,
    current_password: "",
}).dontRemember("current_password");
const credentials = useForm({
    password: "",
    password_confirmation: "",
    current_password: "",
}).dontRemember("password", "password_confirmation", "current_password");
const accessChanged = computed(
    () =>
        privileges.is_active !== props.account.is_active ||
        privileges.is_superadmin !== props.account.is_superadmin,
);
watch(
    [
        () => props.account.ulid,
        () => props.account.name,
        () => props.account.username,
    ],
    () => {
        identity.defaults({
            name: props.account.name,
            username: props.account.username,
        });
        identity.reset();
    },
);
watch(
    [
        () => props.account.ulid,
        () => props.account.is_active,
        () => props.account.is_superadmin,
    ],
    () => {
        privileges.defaults({
            is_active: props.account.is_active,
            is_superadmin: props.account.is_superadmin,
            current_password: "",
        });
        privileges.reset();
    },
);
watch(
    () => props.account.ulid,
    () => {
        identity.clearErrors();
        privileges.clearErrors();
        credentials.resetAndClearErrors();
    },
);
const confirmAction = ref<"access" | "password" | null>(null);
function saveIdentity() {
    identity.patch(update({ user: props.account.ulid }).url, {
        preserveScroll: true,
        errorBag: "identity",
        onError: () => toast.error("Periksa kembali identitas akun."),
    });
}
function saveAccess() {
    if (!accessChanged.value) return;
    confirmAction.value = "access";
}
function submitAccess() {
    confirmAction.value = null;
    privileges.patch(access({ user: props.account.ulid }).url, {
        preserveScroll: true,
        errorBag: "access",
        onError: () =>
            toast.error("Perubahan akses gagal. Periksa pesan validasi."),
        onFinish: () => privileges.reset("current_password"),
    });
}
function resetPassword() {
    confirmAction.value = "password";
}
function submitPassword() {
    confirmAction.value = null;
    credentials.put(password({ user: props.account.ulid }).url, {
        preserveScroll: true,
        errorBag: "password",
        onError: () =>
            toast.error("Reset password gagal. Periksa pesan validasi."),
        onFinish: () => credentials.reset(),
    });
}
const actionNames: Record<string, string> = {
    created: "Akun dibuat",
    profile_updated: "Identitas diperbarui",
    access_updated: "Akses diperbarui",
    password_reset: "Password direset",
    password_changed: "Password diubah",
    superadmin_bootstrapped: "Superadmin pertama ditetapkan",
    foundation_initialized: "Fondasi akun diinisialisasi",
};
const fields: { key: keyof Snapshot; label: string }[] = [
    { key: "name", label: "Nama" },
    { key: "username", label: "Username" },
    { key: "is_active", label: "Status" },
    { key: "is_superadmin", label: "Hak akses" },
];
function valueOf(snapshot: Snapshot | null, key: keyof Snapshot) {
    const value = snapshot?.[key];
    if (value === undefined || value === null) return "—";
    if (key === "is_active") return value ? "Aktif" : "Nonaktif";
    if (key === "is_superadmin") return value ? "Superadmin" : "Kasir";
    return String(value);
}
function date(value: string) {
    return new Date(value).toLocaleString("id-ID", {
        timeZone: "Asia/Jakarta",
    });
}
</script>

<template>
    <Head :title="`Detail akun - ${account.name}`" />
    <main :key="account.ulid" class="space-y-5 p-4 sm:p-6">
        <Link :href="index()" class="text-sm underline"
            >Kembali ke daftar akun</Link
        >
        <div>
            <h1 class="text-xl font-semibold break-words">
                {{ account.name }}
            </h1>
            <p class="text-sm text-muted-foreground">
                @{{ account.username }} ·
                {{ account.is_superadmin ? "Superadmin" : "Kasir" }} ·
                {{ account.is_active ? "Aktif" : "Nonaktif"
                }}<span v-if="isSelf"> · Akun Anda</span>
            </p>
        </div>
        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section class="space-y-3 rounded border p-4">
                <h2 class="font-semibold">Identitas akun</h2>
                <form class="space-y-3" @submit.prevent="saveIdentity">
                    <div class="grid gap-1">
                        <Label for="edit-name" required>Nama</Label
                        ><Input
                            id="edit-name"
                            v-model="identity.name"
                            required
                            maxlength="255"
                        /><InputError :message="identity.errors.name" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="edit-username" required>Username</Label
                        ><Input
                            id="edit-username"
                            v-model="identity.username"
                            required
                            minlength="3"
                            maxlength="50"
                            pattern="[a-zA-Z0-9][a-zA-Z0-9._\-]*"
                        /><InputError :message="identity.errors.username" />
                    </div>
                    <Button :disabled="identity.processing || !identity.isDirty"
                        >Simpan identitas</Button
                    >
                </form>
            </section>
            <section class="space-y-3 rounded border p-4">
                <h2 class="font-semibold">Status & hak akses</h2>
                <p v-if="isSelf" class="text-sm text-muted-foreground">
                    Anda tidak dapat mengubah hak akses sendiri dari panel ini.
                </p>
                <form v-else class="space-y-3" @submit.prevent="saveAccess">
                    <label class="flex items-center gap-2 text-sm"
                        ><input
                            v-model="privileges.is_active"
                            type="checkbox"
                        />
                        Akun aktif</label
                    ><InputError :message="privileges.errors.is_active" />
                    <label class="flex items-center gap-2 text-sm"
                        ><input
                            v-model="privileges.is_superadmin"
                            type="checkbox"
                        />
                        Berikan hak Superadmin</label
                    ><InputError :message="privileges.errors.is_superadmin" />
                    <p class="text-sm text-muted-foreground">
                        Perubahan akses mencabut sesi login lama akun ini.
                    </p>
                    <div class="grid gap-1">
                        <Label for="access-current" required
                            >Password Anda</Label
                        ><Input
                            id="access-current"
                            v-model="privileges.current_password"
                            type="password"
                            required
                            autocomplete="current-password"
                        /><InputError
                            :message="privileges.errors.current_password"
                        />
                    </div>
                    <Button :disabled="privileges.processing || !accessChanged"
                        >Simpan akses</Button
                    >
                </form>
            </section>
            <section class="space-y-3 rounded border p-4 lg:col-span-2">
                <h2 class="font-semibold">Reset password</h2>
                <p v-if="isSelf" class="text-sm text-muted-foreground">
                    Gunakan pengaturan keamanan akun pribadi untuk mengganti
                    password Anda.
                </p>
                <form
                    v-else
                    class="max-w-xl space-y-3"
                    @submit.prevent="resetPassword"
                >
                    <div class="grid gap-1">
                        <Label for="reset-current" required
                            >Password Anda (Superadmin)</Label
                        ><Input
                            id="reset-current"
                            v-model="credentials.current_password"
                            type="password"
                            required
                            autocomplete="current-password"
                        /><InputError
                            :message="credentials.errors.current_password"
                        />
                    </div>
                    <div class="grid gap-1">
                        <Label for="reset-password" required
                            >Password baru untuk pengguna</Label
                        ><Input
                            id="reset-password"
                            v-model="credentials.password"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                        /><InputError :message="credentials.errors.password" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="reset-confirm" required
                            >Konfirmasi password baru</Label
                        ><Input
                            id="reset-confirm"
                            v-model="credentials.password_confirmation"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                        /><InputError
                            :message="credentials.errors.password_confirmation"
                        />
                    </div>
                    <p
                        v-if="
                            credentials.password_confirmation &&
                            credentials.password !==
                                credentials.password_confirmation
                        "
                        class="text-sm text-destructive"
                    >
                        Konfirmasi password tidak cocok.
                    </p>
                    <Button
                        :disabled="
                            credentials.processing ||
                            credentials.password !==
                                credentials.password_confirmation
                        "
                        >Reset password</Button
                    >
                </form>
            </section>
        </div>
        <section class="space-y-3 rounded border p-4">
            <h2 class="font-semibold">Riwayat perubahan</h2>
            <p
                v-if="!histories.data.length"
                class="text-sm text-muted-foreground"
            >
                Belum ada riwayat.
            </p>
            <article
                v-for="history in histories.data"
                :key="history.id"
                class="space-y-2 border-t pt-3 text-sm"
            >
                <div class="flex flex-wrap justify-between gap-2">
                    <strong>{{
                        actionNames[history.action] || history.action
                    }}</strong
                    ><span class="text-muted-foreground"
                        >{{ date(history.created_at) }} WIB</span
                    >
                </div>
                <p class="text-muted-foreground">
                    Oleh:
                    {{
                        history.actor
                            ? `${history.actor.name} (@${history.actor.username})`
                            : "Sistem / console"
                    }}<span
                        v-if="history.actor && !history.actor_is_historical"
                    >
                        (profil saat ini; log lama)</span
                    >
                </p>
                <template v-for="field in fields" :key="field.key"
                    ><div
                        v-if="
                            history.before?.[field.key] !==
                            history.after?.[field.key]
                        "
                        class="break-words"
                    >
                        {{ field.label }}:
                        {{ valueOf(history.before, field.key) }} →
                        {{ valueOf(history.after, field.key) }}
                    </div></template
                >
            </article>
            <div
                class="flex flex-wrap items-center justify-between gap-2 text-sm"
            >
                <span
                    >Halaman {{ histories.current_page }} /
                    {{ histories.last_page }}</span
                >
                <div class="flex gap-3">
                    <Link
                        v-if="histories.prev_page_url"
                        :href="histories.prev_page_url"
                        class="underline"
                        >Sebelumnya</Link
                    ><Link
                        v-if="histories.next_page_url"
                        :href="histories.next_page_url"
                        class="underline"
                        >Berikutnya</Link
                    >
                </div>
            </div>
        </section>
    </main>
    <Dialog
        :open="confirmAction !== null"
        @update:open="
            (open) => {
                if (!open) confirmAction = null;
            }
        "
    >
        <DialogContent class="max-h-[85dvh] overflow-y-auto">
            <DialogHeader
                ><DialogTitle>{{
                    confirmAction === "access"
                        ? "Konfirmasi perubahan akses"
                        : "Konfirmasi reset password"
                }}</DialogTitle
                ><DialogDescription
                    >Tindakan ini akan mencabut sesi login lama akun
                    {{ account.username }}.</DialogDescription
                ></DialogHeader
            >
            <DialogFooter
                ><Button
                    type="button"
                    variant="outline"
                    @click="confirmAction = null"
                    >Batal</Button
                ><Button
                    type="button"
                    @click="
                        confirmAction === 'access'
                            ? submitAccess()
                            : submitPassword()
                    "
                    >Ya, konfirmasi</Button
                ></DialogFooter
            >
        </DialogContent>
    </Dialog>
</template>
