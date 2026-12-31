<script setup lang="ts">
import type { PageMeta } from "@/lib/pagination";
import PageControls from "@/components/shared/PageControls.vue";
import ScrollRegion from "@/components/shared/ScrollRegion.vue";
import { Head, Link } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { dashboard } from "@/routes/admin";
import { index } from "@/routes/admin/catalog";
import { ADMIN_RENTALS_PATH, rentalDetailUrl } from "@/lib/rentalManagement";
defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Admin Panel", href: dashboard() },
            { title: "Master Barang", href: index() },
        ],
    },
});
type Snapshot = Record<string, unknown>;
type Entry = {
    id: number;
    action: string;
    before: Snapshot | null;
    after: Snapshot | null;
    reason: string | null;
    actor: { name: string; username: string } | null;
    actor_is_historical: boolean;
    rental_ulid: string | null;
    created_at: string;
};
defineProps<{
    item: { name: string; ulid: string };
    histories: PageMeta & {
        data: Entry[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
const labels: Record<string, string> = {
    name: "Nama",
    is_active: "Status",
    rental_price: "Harga sewa per hari (lama)",
    daily_rate_override: "Tarif khusus per hari",
    image_version: "Foto barang",
    total_quantity: "Total stok",
    rented_quantity: "Disewa",
};
function display(key: string, value: unknown): string {
    if (value === undefined) return "—";
    if (key === "daily_rate_override" && value === null) return "Tarif default";
    if (key === "image_version") return value ? "Foto (" + String(value).slice(0, 8) + ")" : "Tanpa foto";
    if (value === null) return "—";
    if (key === "is_active") return value ? "Aktif" : "Nonaktif";
    if (key === "rental_price" || key === "daily_rate_override")
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            maximumFractionDigits: 0,
        }).format(Number(value));
    return String(value);
}
function changed(entry: Entry) {
    return Object.keys(labels).filter(
        (k) =>
            (entry.after?.[k] !== undefined || entry.before?.[k] !== undefined) &&
            JSON.stringify(entry.before?.[k]) !==
            JSON.stringify(entry.after?.[k]),
    );
}
</script>
<template>
    <Head title="Riwayat barang" />
    <main class="min-w-0 space-y-4 p-4 sm:p-6">
        <Button as-child variant="outline"
            ><Link :href="index()">Kembali</Link></Button
        >
        <div>
            <h1 class="break-words text-xl font-semibold">{{ item.name }}</h1>
            <p class="text-sm text-muted-foreground">
                Riwayat perubahan · {{ histories.total }} catatan
            </p>
        </div>
        <ScrollRegion label="Riwayat" :reset-key="histories.current_page + ':' + histories.per_page"><div class="space-y-2"><section
            v-for="entry in histories.data"
            :key="entry.id"
            class="space-y-3 rounded-md border p-4"
        >
            <div>
                <h2 class="font-medium">
                    {{
                        entry.action === "created"
                            ? "Dibuat"
                            : entry.action === "stock_adjusted"
                              ? "Stok disesuaikan"
                              : entry.action === "rental_allocated"
                                ? "Stok dialokasikan untuk sewa"
                                : entry.action === "rental_adjusted" ? "Alokasi stok dikoreksi" : entry.action === "rental_returned" ? "Stok dikembalikan dari sewa" : entry.action === "rental_cancelled" ? "Alokasi stok dilepas (pembatalan)" : "Diperbarui"
                    }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ entry.actor?.name ?? "Sistem"
                    }}<span v-if="entry.actor && !entry.actor_is_historical">
                        (profil saat ini; log lama)</span
                    >
                    ·
                    {{
                        new Date(entry.created_at).toLocaleString("id-ID", {
                            timeZone: "Asia/Jakarta",
                        })
                    }}
                </p>
            </div>
            <p v-if="entry.rental_ulid" class="text-sm">
                Transaksi terkait:
                <Link :href="rentalDetailUrl(ADMIN_RENTALS_PATH, entry.rental_ulid, 'detail')" class="break-all font-medium underline underline-offset-4">#{{ entry.rental_ulid }}</Link>
            </p>
            <p v-if="entry.reason" class="break-words text-sm">
                Alasan: {{ entry.reason }}
            </p>
            <div
                v-for="key in changed(entry)"
                :key="key"
                class="grid gap-1 border-t pt-2 text-sm sm:grid-cols-3"
            >
                <strong>{{ labels[key] }}</strong
                ><span class="break-words text-muted-foreground">{{
                    display(key, entry.before?.[key])
                }}</span
                ><span class="break-words">{{
                    display(key, entry.after?.[key])
                }}</span>
            </div>
        </section></div></ScrollRegion>
        <p
            v-if="!histories.data.length"
            class="rounded border p-4 text-sm text-muted-foreground"
        >
            Belum ada riwayat.
        </p>
        <PageControls :page="histories" label="riwayat" />
    </main>
</template>
