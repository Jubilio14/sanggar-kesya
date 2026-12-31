<script setup lang="ts">
import type { PageMeta } from "@/lib/pagination";
import PageControls from "@/components/shared/PageControls.vue";
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { useForm } from "@inertiajs/vue3";
import { computed, nextTick, ref, watch } from "vue";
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
import { access, password, update } from "@/routes/admin/users";

import { ArrowLeft, ChevronRight, History as HistoryIcon, KeyRound, Pencil, ShieldCheck } from '@lucide/vue';
import { getInitials } from '@/composables/useInitials';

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
    context: { search: string; status: string; page: number; per_page: number };
    histories: PageMeta & {
        data: History[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
const emit = defineEmits<{ close: [] }>();
type Panel = 'overview' | 'identity' | 'access' | 'password' | 'history';
const panel = ref<Panel>('overview');
const heading = ref<HTMLElement>();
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
const busy = computed(() => identity.processing || privileges.processing || credentials.processing);
const title = computed(() => confirmAction.value ? (confirmAction.value === 'access' ? 'Konfirmasi perubahan akses' : 'Konfirmasi reset password') :
    ({ overview: 'Detail akun', identity: 'Edit identitas', access: 'Status & hak akses', password: 'Reset password', history: 'Riwayat perubahan' }[panel.value]));
function go(next: Panel) {
    if (busy.value) return;
    confirmAction.value = null;
    identity.resetAndClearErrors();
    privileges.resetAndClearErrors();
    credentials.resetAndClearErrors();
    panel.value = next;
}
function close() { if (!busy.value) { go('overview'); emit('close'); } }
watch([panel, confirmAction], async () => {
    await nextTick();
    heading.value?.focus({ preventScroll: true });
});

function saveIdentity() {
    if (busy.value) return;
    identity.patch(update({ user: props.account.ulid }, { query: props.context }).url, {
        preserveScroll: true,
        errorBag: "identity",
        onSuccess: () => { panel.value = "overview"; },
        onError: () => toast.error("Periksa kembali identitas akun."),
    });
}
function saveAccess() {
    if (busy.value) return;
    if (!accessChanged.value) return;
    confirmAction.value = "access";
}
function submitAccess() {
    if (busy.value) return;
    confirmAction.value = null;
    privileges.patch(access({ user: props.account.ulid }, { query: props.context }).url, {
        preserveScroll: true,
        errorBag: "access",
        onSuccess: () => { panel.value = "overview"; },
        onError: () =>
            toast.error("Perubahan akses gagal. Periksa pesan validasi."),
        onFinish: () => privileges.reset("current_password"),
    });
}
function resetPassword() {
    if (busy.value) return;
    confirmAction.value = "password";
}
function submitPassword() {
    if (busy.value) return;
    confirmAction.value = null;
    credentials.put(password({ user: props.account.ulid }, { query: props.context }).url, {
        preserveScroll: true,
        errorBag: "password",
        onSuccess: () => { panel.value = "overview"; },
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
    <Dialog :open="true" @update:open="value => { if (!value) close() }">
        <DialogContent class="flex max-h-[min(90dvh,48rem)] flex-col overflow-hidden sm:max-w-[34rem]" :show-close-button="!busy"
            @escape-key-down="event => { if (busy) event.preventDefault() }"
            @interact-outside="event => { if (busy) event.preventDefault() }">
            <DialogHeader class="shrink-0 pr-6">
                <button v-if="panel !== 'overview' || confirmAction" type="button" :disabled="busy" class="mb-1 inline-flex w-fit items-center gap-1.5 text-xs font-medium text-primary hover:underline" @click="confirmAction ? confirmAction = null : go('overview')"><ArrowLeft class="size-3.5" /> Kembali</button>
                <DialogTitle><span ref="heading" tabindex="-1" class="outline-none">{{ title }}</span></DialogTitle>
                <DialogDescription>{{ panel === 'overview' ? 'Informasi dan pengaturan akun pengguna.' : account.name + ' · @' + account.username }}</DialogDescription>
            </DialogHeader>
            <ScrollRegion label="Detail pengguna" viewport-class="max-h-[min(65dvh,36rem)]" :reset-key="panel + ':' + (confirmAction ?? '')">
                <div class="space-y-4 p-0.5">
                    <template v-if="confirmAction">
                        <p class="rounded-lg border bg-muted/40 p-4 text-sm">Tindakan ini akan mencabut sesi login lama akun <strong>@{{ account.username }}</strong>. {{ confirmAction === 'access' ? 'Pastikan status dan hak akses sudah benar.' : 'Pengguna harus masuk menggunakan password baru.' }}</p>
                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="outline" @click="confirmAction = null">Batal</Button>
                            <Button type="button" @click="confirmAction === 'access' ? submitAccess() : submitPassword()">Ya, konfirmasi</Button>
                        </div>
                    </template>
                    <template v-else-if="panel === 'overview'">
                        <div class="flex min-w-0 items-center gap-3 rounded-xl border bg-background/60 p-4">
                            <div class="grid size-14 shrink-0 place-items-center rounded-full bg-accent text-lg font-semibold text-primary" aria-hidden="true">{{ getInitials(account.name) }}</div>
                            <div class="min-w-0 flex-1">
                                <h2 class="text-lg font-semibold [overflow-wrap:anywhere]">{{ account.name }} <span v-if="isSelf" class="text-xs font-normal text-muted-foreground">(Anda)</span></h2>
                                <p class="text-sm text-muted-foreground [overflow-wrap:anywhere]">@{{ account.username }}</p>
                                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                                    <span class="rounded-md border px-2 py-1 font-medium" :class="account.is_superadmin ? 'bg-accent text-primary' : 'bg-card'">{{ account.is_superadmin ? 'Superadmin' : 'Kasir' }}</span>
                                    <span class="inline-flex items-center gap-1.5 font-medium" :class="account.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'"><span class="size-1.5 rounded-full bg-current" />{{ account.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="divide-y rounded-xl border">
                            <button type="button" class="flex w-full cursor-pointer items-center gap-3 px-3 py-3.5 text-left hover:bg-muted/40" @click="go('identity')"><Pencil class="size-4 shrink-0 text-primary" /><span class="flex-1 text-sm font-medium">Edit identitas</span><ChevronRight class="size-4 text-muted-foreground" /></button>
                            <button v-if="!isSelf" type="button" class="flex w-full cursor-pointer items-center gap-3 px-3 py-3.5 text-left hover:bg-muted/40" @click="go('access')"><ShieldCheck class="size-4 shrink-0 text-primary" /><span class="flex-1 text-sm font-medium">Status & hak akses</span><ChevronRight class="size-4 text-muted-foreground" /></button>
                            <button v-if="!isSelf" type="button" class="flex w-full cursor-pointer items-center gap-3 px-3 py-3.5 text-left hover:bg-muted/40" @click="go('password')"><KeyRound class="size-4 shrink-0 text-primary" /><span class="flex-1 text-sm font-medium">Reset password</span><ChevronRight class="size-4 text-muted-foreground" /></button>
                            <button type="button" class="flex w-full cursor-pointer items-center gap-3 px-3 py-3.5 text-left hover:bg-muted/40" @click="go('history')"><HistoryIcon class="size-4 shrink-0 text-primary" /><span class="flex-1 text-sm font-medium">Riwayat ({{ histories.total }})</span><ChevronRight class="size-4 text-muted-foreground" /></button>
                        </div>
                        <p v-if="isSelf" class="text-xs text-muted-foreground">Hak akses akun sendiri tidak dapat diubah. Ubah password melalui pengaturan akun pribadi.</p>
                    </template>
                    <template v-else-if="panel === 'identity'"><form class="space-y-3" @submit.prevent="saveIdentity"><fieldset :disabled="busy" class="space-y-3 disabled:opacity-70">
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
                </fieldset></form></template>
                    <template v-else-if="panel === 'access' && !isSelf"><form  class="space-y-3" @submit.prevent="saveAccess"><fieldset :disabled="busy" class="space-y-3 disabled:opacity-70">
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
                </fieldset></form></template>
                    <template v-else-if="panel === 'password' && !isSelf"><form

                    class="space-y-3"
                    @submit.prevent="resetPassword"
                ><fieldset :disabled="busy" class="space-y-3 disabled:opacity-70">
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
                </fieldset></form></template>
                    <template v-else-if="panel === 'history'"><p
                v-if="!histories.data.length"
                class="text-sm text-muted-foreground"
            >
                Belum ada riwayat.
            </p>
            <ScrollRegion viewport-class="max-h-[min(39dvh,20rem)]" label="Riwayat" :reset-key="histories.current_page + ':' + histories.per_page"><div class="space-y-2"><article
                v-for="history in histories.data"
                :key="history.id"
                class="space-y-2 rounded-lg border bg-background/60 p-3 text-sm"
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
            </article></div></ScrollRegion>
            <PageControls compact :page="histories" label="riwayat" page-key="history_page" />
        </template>
                </div>
            </ScrollRegion>
            <DialogFooter v-if="panel === 'overview'" class="shrink-0"><Button variant="outline" type="button" @click="close">Tutup</Button></DialogFooter>
        </DialogContent>
    </Dialog>
</template>
