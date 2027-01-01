<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { CheckCircle2, ShieldCheck, TriangleAlert } from '@lucide/vue';
import { ref } from 'vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/security';

const props = defineProps<{
    passwordRules: string;
    strictPasswordPolicy: boolean;
    passwordChanged: boolean;
}>();

const page = usePage();
const attempted = ref(false);
const requestProblem = ref('');

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Keamanan', href: edit() }],
    },
});

function onStart() {
    attempted.value = true;
    requestProblem.value = '';
}

function onRequestProblem() {
    requestProblem.value = 'Status perubahan belum dapat dipastikan. Periksa koneksi, lalu pastikan password baru bisa digunakan sebelum mencoba kembali.';
}
</script>

<template>
    <Head title="Keamanan akun" />

    <section class="space-y-5 rounded-xl border bg-card p-4 sm:p-6">
        <div class="flex items-start gap-3">
            <div class="rounded-lg bg-primary/10 p-2.5 text-primary">
                <ShieldCheck class="size-5" aria-hidden="true" />
            </div>
            <Heading
                variant="small"
                title="Ganti password"
                description="Ubah password akun yang sedang kamu gunakan."
            />
        </div>

        <div
            v-if="props.passwordChanged && !attempted"
            role="status"
            class="flex items-start gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"
        >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div>
                <p class="font-semibold">Password berhasil diubah.</p>
                <p>Gunakan password baru saat masuk berikutnya. Sesi pada perangkat lain telah dicabut.</p>
            </div>
        </div>

        <Form
            :action="SecurityController.update.url()"
            method="put"
            :options="{ preserveScroll: true }"
            reset-on-success
            :reset-on-error="['current_password', 'password', 'password_confirmation']"
            @start="onStart"
            @network-error="onRequestProblem"
            @http-exception="onRequestProblem"
            class="space-y-5"
            v-slot="{ errors, processing }"
        >
            <div
                v-if="requestProblem || errors.current_password || errors.password || errors.password_confirmation"
                role="alert"
                class="flex items-start gap-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"
            >
                <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <span>{{ requestProblem || 'Password belum diubah. Periksa isian di bawah, lalu coba lagi.' }}</span>
            </div>

            <input
                type="text"
                name="username"
                autocomplete="username"
                :value="page.props.auth.user.username"
                readonly
                tabindex="-1"
                class="sr-only"
                aria-hidden="true"
            />

            <div class="grid gap-2">
                <Label for="current_password" required>Password saat ini</Label>
                <PasswordInput
                    id="current_password"
                    required
                    name="current_password"
                    autocomplete="current-password"
                    placeholder="Masukkan password saat ini"
                    :aria-invalid="Boolean(errors.current_password)"
                />
                <InputError :message="errors.current_password" />
            </div>

            <div class="grid gap-2">
                <Label for="password" required>Password baru</Label>
                <PasswordInput
                    id="password"
                    required
                    name="password"
                    autocomplete="new-password"
                    placeholder="Masukkan password baru"
                    :passwordrules="props.passwordRules"
                    :aria-invalid="Boolean(errors.password)"
                    aria-describedby="password-requirements"
                />
                <p id="password-requirements" class="text-xs leading-relaxed text-muted-foreground">
                    Minimal 8 karakter dan berbeda dari password saat ini.
                    <template v-if="props.strictPasswordPolicy">
                        Gunakan huruf besar, huruf kecil, angka, dan simbol. Password yang diketahui pernah bocor tidak dapat digunakan.
                    </template>
                </p>
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation" required>Konfirmasi password baru</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    name="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Ulangi password baru"
                    :passwordrules="props.passwordRules"
                    :aria-invalid="Boolean(errors.password_confirmation)"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="flex justify-end border-t pt-4">
                <Button type="submit" :disabled="processing" data-test="update-password-button">
                    <Spinner v-if="processing" />
                    {{ processing ? 'Menyimpan...' : 'Simpan password' }}
                </Button>
            </div>
        </Form>
    </section>
</template>
