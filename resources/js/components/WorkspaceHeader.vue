<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { logout } from '@/routes';
import { dashboard as adminDashboard } from '@/routes/admin';
import { dashboard as posDashboard } from '@/routes/pos';
import { show as printerSettings } from '@/routes/pos/printer';
import { index as monitoringIndex } from '@/routes/pos/monitoring';
import { create as createRental, index as rentalIndex } from '@/routes/pos/rentals';
import { edit as editProfile } from '@/routes/profile';

const props = defineProps<{ workspace: 'pos' | 'account' }>();
const page = usePage();
const user = computed(() => page.props.auth.user);
const handleLogout = () => router.flushAll();
</script>

<template>
    <header class="flex flex-wrap items-center justify-between gap-3 border-b bg-background px-4 py-3 sm:px-6">
        <div class="min-w-0">
            <span class="font-semibold">{{ page.props.name }}</span>
            <p class="text-xs text-muted-foreground">{{ props.workspace === 'pos' ? 'Workspace Kasir' : 'Pengaturan Akun' }}</p>
        </div>
        <nav class="flex flex-wrap items-center gap-2 text-sm" aria-label="Navigasi workspace">
            <span class="max-w-40 truncate text-muted-foreground">{{ user.name }}</span>
            <Link :href="posDashboard()" class="rounded border px-3 py-2">{{ props.workspace === 'pos' ? 'Beranda Kasir' : 'Buka Kasir' }}</Link>
            <Link v-if="props.workspace === 'pos'" :href="createRental()" class="rounded-md bg-primary px-3 py-2 font-medium text-primary-foreground" data-test="pos-new-rental">Sewa Baru</Link>
            <Link v-if="props.workspace === 'pos'" :href="rentalIndex({ query: { status: 'active' } })" class="rounded border px-3 py-2">Pengembalian</Link>
            <Link v-if="props.workspace === 'pos'" :href="monitoringIndex()" class="rounded border px-3 py-2">Monitoring</Link>
            <Link v-if="props.workspace === 'pos'" :href="rentalIndex()" class="rounded border px-3 py-2">Riwayat Transaksi</Link>
            <a v-if="props.workspace === 'pos'" :href="printerSettings().url" class="rounded border px-3 py-2">Printer</a>
            <Link v-if="user.is_superadmin" :href="adminDashboard()" class="rounded border px-3 py-2" data-test="open-admin">Admin Panel</Link>
            <Link v-if="props.workspace !== 'account'" :href="editProfile()" class="rounded border px-3 py-2">Akun</Link>
            <Link :href="logout()" as="button" class="rounded border px-3 py-2" @click="handleLogout">Keluar</Link>
        </nav>
    </header>
</template>
