<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import { toast } from "vue-sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from "@/components/ui/dialog";
import InputError from "@/components/InputError.vue";
import { useAutoFilter } from "@/composables/useAutoFilter";
import { dashboard } from "@/routes/admin";
import { index } from "@/routes/admin/catalog";
import * as productsRoutes from "@/routes/admin/products";

defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Admin Panel", href: dashboard() },
            { title: "Barang & Stok", href: index() },
        ],
    },
});
type Product = {
    ulid: string;
    name: string;
    is_active: boolean;
    rental_price: number;
    total_quantity: number;
    rented_quantity: number;
    available_quantity: number;
};
type Filters = { search: string; status: string };
const props = defineProps<{
    rows: {
        data: Product[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
}>();
const filters = ref({ ...props.filters });
const stopFilter = useAutoFilter(index().url, filters);
const dialog = ref<"product" | "stock" | null>(null);
const target = ref<Product | null>(null);
const productForm = useForm({
    name: "",
    rental_price: 0,
    total_quantity: 0,
    is_active: true,
});
const stockForm = useForm({ delta: 1, reason: "" });
const rupiah = (value: number) =>
    new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(value);
function openForm(kind: "product" | "stock", item: Product | null = null) {
    stopFilter();
    target.value = item;
    productForm.reset();
    productForm.clearErrors();
    stockForm.reset();
    stockForm.clearErrors();
    if (kind === "product") {
        if (item) {
            Object.assign(productForm, {
                name: item.name,
                rental_price: item.rental_price,
                total_quantity: item.total_quantity,
                is_active: item.is_active,
            });
        }
    }
    dialog.value = kind;
}
const callbacks = {
    preserveScroll: true,
    onSuccess: () => {
        dialog.value = null;
        filters.value = { ...props.filters };
    },
    onError: () =>
        toast.error("Data belum dapat disimpan. Periksa pesan validasi."),
};
function saveProduct() {
    if (target.value)
        productForm
            .transform(({ total_quantity: _total, ...data }) => data)
            .patch(
                productsRoutes.update({ product: target.value.ulid }).url,
                callbacks,
            );
    else
        productForm
            .transform((data) => data)
            .post(productsRoutes.store().url, callbacks);
}
function saveStock() {
    if (target.value)
        stockForm.post(
            productsRoutes.stock({ product: target.value.ulid }).url,
            callbacks,
        );
}
function closeDialog(open: boolean) {
    if (!open && !productForm.processing && !stockForm.processing)
        dialog.value = null;
}
function historyUrl(item: Product) {
    return productsRoutes.history({ product: item.ulid });
}
</script>

<template>
    <Head title="Barang & Stok" />
    <main class="min-w-0 space-y-4 p-4 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Barang & Stok</h1>
                <p class="text-sm text-muted-foreground">
                    Pantau ketersediaan barang persewaan.
                </p>
            </div>
            <Button @click="openForm('product')">Tambah barang</Button>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div class="grid gap-1">
                <Label for="catalog-search">Cari nama</Label
                ><Input
                    id="catalog-search"
                    v-model="filters.search"
                    maxlength="100"
                    placeholder="Cari..."
                />
            </div>
            <div class="grid gap-1">
                <Label for="catalog-status">Status</Label
                ><select
                    id="catalog-status"
                    v-model="filters.status"
                    class="h-10 w-full rounded-md border bg-background px-2 text-sm"
                >
                    <option value="">Semua</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
            </div>
            <Button
                class="self-end"
                variant="ghost"
                @click="filters = { search: '', status: '' }"
                >Reset filter</Button
            >
        </div>
        <!-- Mobile cards avoid horizontal page overflow. Desktop uses a table. -->
        <div class="space-y-3 md:hidden">
            <article
                v-for="item in rows.data"
                :key="item.ulid"
                class="space-y-3 rounded-lg border p-4"
            >
                <div class="flex justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="break-words font-medium">{{ item.name }}</h2>
                        <p class="break-words text-sm text-muted-foreground">
                            {{ rupiah(item.rental_price) }} / hari
                        </p>
                    </div>
                    <span class="text-sm">{{
                        item.is_active ? "Aktif" : "Nonaktif"
                    }}</span>
                </div>
                <div class="grid grid-cols-3 gap-2 text-sm">
                    <div>
                        Total<br /><strong>{{ item.total_quantity }}</strong>
                    </div>
                    <div>
                        Disewa<br /><strong>{{ item.rented_quantity }}</strong>
                    </div>
                    <div>
                        Tersedia<br /><strong>{{
                            item.available_quantity
                        }}</strong>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        @click="openForm('product', item)"
                        >Edit</Button
                    ><Button
                        variant="outline"
                        size="sm"
                        @click="openForm('stock', item)"
                        >Stok</Button
                    ><Button as-child variant="ghost" size="sm"
                        ><Link :href="historyUrl(item)">Riwayat</Link></Button
                    >
                </div>
            </article>
        </div>
        <div class="hidden overflow-x-auto rounded-md border md:block">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted">
                    <tr>
                        <th class="p-3">Nama</th>
                        <th class="p-3">Harga sewa / hari</th>
                        <th class="p-3">Total</th>
                        <th class="p-3">Disewa</th>
                        <th class="p-3">Tersedia</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in rows.data"
                        :key="item.ulid"
                        class="border-t"
                    >
                        <td class="max-w-48 break-words p-3 font-medium">
                            {{ item.name }}
                        </td>
                        <td class="p-3">{{ rupiah(item.rental_price) }} / hari</td>
                        <td class="p-3">{{ item.total_quantity }}</td>
                        <td class="p-3">{{ item.rented_quantity }}</td>
                        <td class="p-3 font-semibold">
                            {{ item.available_quantity }}
                        </td>
                        <td class="p-3">
                            {{ item.is_active ? "Aktif" : "Nonaktif" }}
                        </td>
                        <td class="p-3">
                            <div class="flex flex-wrap gap-1">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="openForm('product', item)"
                                    >Edit</Button
                                ><Button
                                    variant="outline"
                                    size="sm"
                                    @click="openForm('stock', item)"
                                    >Stok</Button
                                ><Button as-child variant="ghost" size="sm"
                                    ><Link :href="historyUrl(item)"
                                        >Riwayat</Link
                                    ></Button
                                >
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-if="!rows.data.length"
            class="rounded-md border p-6 text-center text-sm text-muted-foreground"
        >
            Tidak ada data yang ditemukan.
        </p>
        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <span
                >{{ rows.total }} data · Halaman {{ rows.current_page }} /
                {{ rows.last_page }}</span
            >
            <div class="flex gap-2">
                <Button
                    v-if="rows.prev_page_url"
                    as-child
                    variant="outline"
                    size="sm"
                    ><Link :href="rows.prev_page_url">Sebelumnya</Link></Button
                ><Button
                    v-if="rows.next_page_url"
                    as-child
                    variant="outline"
                    size="sm"
                    ><Link :href="rows.next_page_url">Berikutnya</Link></Button
                >
            </div>
        </div>
    </main>
    <Dialog :open="dialog !== null" @update:open="closeDialog">
        <DialogContent
            class="max-h-[85dvh] overflow-y-auto"
            :show-close-button="
                !productForm.processing && !stockForm.processing
            "
        >
            <DialogHeader
                ><DialogTitle>{{
                    dialog === "stock"
                        ? "Penyesuaian stok"
                        : target
                          ? "Edit barang"
                          : "Tambah barang"
                }}</DialogTitle
                ><DialogDescription>{{
                    dialog === "stock"
                        ? "Penyesuaian jumlah fisik, bukan pemasukan atau pengeluaran uang."
                        : "Lengkapi informasi master data."
                }}</DialogDescription></DialogHeader
            >
            <form
                v-if="dialog === 'product'"
                class="space-y-4"
                @submit.prevent="saveProduct"
            >
                <div class="grid gap-1">
                    <Label for="product-name" required>Nama barang</Label
                    ><Input
                        id="product-name"
                        required
                        v-model="productForm.name"
                        maxlength="160"
                    /><InputError :message="productForm.errors.name" />
                </div>
                <div class="grid gap-1">
                    <Label for="product-price" required>Harga sewa per hari (Rp)</Label
                    ><Input
                        id="product-price"
                        required
                        v-model.number="productForm.rental_price"
                        type="number"
                        min="0"
                        step="1"
                    /><InputError :message="productForm.errors.rental_price" />
                </div>
                <div v-if="!target" class="grid gap-1">
                    <Label for="product-quantity" required
                        >Total stok awal</Label
                    ><Input
                        id="product-quantity"
                        required
                        v-model.number="productForm.total_quantity"
                        type="number"
                        min="0"
                        step="1"
                    /><InputError
                        :message="productForm.errors.total_quantity"
                    />
                </div>
                <label class="flex items-center gap-2"
                    ><input
                        v-model="productForm.is_active"
                        type="checkbox"
                    />Aktif</label
                ><InputError
                    :message="productForm.errors.is_active"
                /><DialogFooter
                    ><Button
                        type="button"
                        variant="outline"
                        :disabled="productForm.processing"
                        @click="dialog = null"
                        >Batal</Button
                    ><Button :disabled="productForm.processing"
                        >Simpan</Button
                    ></DialogFooter
                >
            </form>
            <form
                v-else-if="dialog === 'stock' && target"
                class="space-y-4"
                @submit.prevent="saveStock"
            >
                <p class="text-sm">
                    <strong>{{ target.name }}</strong> · Total
                    {{ target.total_quantity }} · Disewa
                    {{ target.rented_quantity }}
                </p>
                <div class="grid gap-1">
                    <Label for="stock-delta" required
                        >Perubahan jumlah (+ / −)</Label
                    ><Input
                        id="stock-delta"
                        required
                        v-model.number="stockForm.delta"
                        type="number"
                        step="1"
                    />
                    <p class="text-xs text-muted-foreground">
                        Contoh: 2 untuk menambah, -2 untuk mengurangi.
                    </p>
                    <InputError :message="stockForm.errors.delta" />
                </div>
                <div class="grid gap-1">
                    <Label for="stock-reason" required>Alasan</Label
                    ><textarea
                        id="stock-reason"
                        required
                        v-model="stockForm.reason"
                        rows="3"
                        maxlength="500"
                        class="rounded-md border bg-background p-2 text-sm"
                    /><InputError :message="stockForm.errors.reason" />
                </div>
                <p class="text-sm">
                    Total setelah penyesuaian (perkiraan):
                    <strong>{{
                        target.total_quantity + Number(stockForm.delta)
                    }}</strong>
                </p>
                <DialogFooter
                    ><Button
                        type="button"
                        variant="outline"
                        :disabled="stockForm.processing"
                        @click="dialog = null"
                        >Batal</Button
                    ><Button :disabled="stockForm.processing"
                        >Konfirmasi stok</Button
                    ></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
