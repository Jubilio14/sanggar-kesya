<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import ProductPicker from '@/components/pos/ProductPicker.vue';
import CartItems from '@/components/pos/CartItems.vue';
import CustomerPicker from '@/components/pos/CustomerPicker.vue';
import RentalSuccess from '@/components/pos/RentalSuccess.vue';
import { useRentalCheckout } from '@/composables/useRentalCheckout';
import { rupiah } from '@/lib/rentalPos';
import { dashboard } from '@/routes/pos';
const props = defineProps<{ today: string }>();
const { cart, customer, pickup, due, discountMode, discountInput, reason, payment, notes, methods, policy, configLoading, configError, processing, pending, result, errors, message, locked, validDates, days, subtotal, discount, validDiscount, total, canSubmit, loadConfig, add, quantity, remove, submit, reset } = useRentalCheckout(props.today);
const picker = ref<InstanceType<typeof ProductPicker> | null>(null);
const confirm = ref(false);
function checkout() { confirm.value = false; void submit(); }
</script>
<template>
    <Head title="Sewa Baru" />
    <div class="mx-auto max-w-7xl space-y-4">
        <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
        <h1 class="text-xl font-semibold">Sewa Baru</h1>
        <p class="text-sm text-muted-foreground">Pilih barang dan lengkapi informasi penyewaan.</p>
        </div>
        <Link :href="dashboard()" class="rounded-md border px-3 py-2 text-sm">Beranda kasir</Link>
        </header>
        <RentalSuccess v-if="result" :result="result" @next="reset" />
        <template v-else>
            <div v-if="message || Object.keys(errors).length" role="alert" class="space-y-2 rounded-lg border border-destructive/50 p-3 text-sm text-destructive">
                <p>{{ message }}</p><ul class="list-disc space-y-1 pl-5"><li v-for="(messages, key) in errors" :key="key">{{ messages.join(' ') }}</li></ul>
                <Button v-if="pending" type="button" :disabled="processing" @click="submit">{{ processing ? 'Memeriksa…' : 'Coba ulang transaksi yang sama' }}</Button>
                <Button v-else-if="errors.expected_subtotal || errors.items || Object.keys(errors).some(k => k.startsWith('items.'))" type="button" variant="outline" @click="picker?.refresh()">Muat ulang katalog</Button>
            </div>
            <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,420px)]">
                <div class="min-w-0 space-y-4">
                    <ProductPicker ref="picker" :cart="cart" :disabled="locked" @add="add" />
                    <CustomerPicker :selected="customer" :disabled="locked" @select="customer = $event" />
                    <section class="space-y-4 rounded-lg border p-4">
                        <h2 class="font-semibold">Informasi sewa</h2>
                        <fieldset :disabled="locked" class="space-y-4">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="min-w-0 space-y-2"><Label for="pickup" required>Tanggal ambil</Label><Input id="pickup" v-model="pickup" type="date" required /></div>
                                <div class="min-w-0 space-y-2">
                                <Label for="due" required>Tanggal kembali</Label>
                                <Input id="due" v-model="due" type="date" :min="pickup" required />
                                </div>
                            </div>
                            <p v-if="!validDates" class="text-sm text-destructive">Tanggal kembali tidak boleh mendahului tanggal ambil dan durasi maksimal 366 hari.</p>
                            <p v-else class="text-sm text-muted-foreground">Durasi sewa: {{ days }} hari. Harga dihitung per unit per hari (minimal 1 hari).</p>
                            <div class="space-y-2">
                            <Label for="notes">Catatan transaksi</Label>
                            <textarea id="notes" v-model="notes" maxlength="1000" rows="2" class="w-full rounded-md border bg-background p-2 text-sm" />
                            </div>
                        </fieldset>
                        <p class="text-xs text-muted-foreground">Stok dialokasikan saat transaksi disimpan, termasuk pengambilan di masa mendatang.</p>
                    </section>
                </div>
                <div class="min-w-0 space-y-4">
                    <CartItems :cart="cart" :days="days" :disabled="locked" @quantity="quantity" @remove="remove" />
                    <section class="space-y-4 rounded-lg border p-4">
                        <h2 class="font-semibold">Harga dan pembayaran</h2>
                        <fieldset :disabled="locked" class="space-y-3">
                            <div class="space-y-2">
                            <Label for="discount-mode" required>Jenis harga</Label>
                            <select id="discount-mode" v-model="discountMode" class="h-9 w-full rounded-md border bg-background px-3 text-sm">
                            <option value="normal">Normal</option>
                            <option value="discount">Diskon nominal (Rp)</option>
                            <option value="free">Gratis / sponsor</option>
                            </select>
                            </div>
                            <div v-if="discountMode === 'discount'" class="space-y-2">
                            <Label for="discount" required>Diskon (Rp)</Label>
                            <Input id="discount" v-model="discountInput" type="number" min="1" :max="subtotal" step="1" required />
                            </div>
                            <p v-if="!validDiscount" class="text-sm text-destructive">Diskon harus berupa rupiah bulat, lebih dari nol dan tidak melebihi subtotal.</p>
                            <div v-if="discountMode !== 'normal'" class="space-y-2">
                            <Label for="discount-reason" required>Alasan {{ discountMode === 'free' ? 'gratis' : 'diskon' }}</Label>
                            <textarea id="discount-reason" v-model="reason" required maxlength="500" rows="2" class="w-full rounded-md border bg-background p-2 text-sm" />
                            </div>
                            <div v-if="validDiscount && total > 0" class="space-y-2">
                            <Label for="payment" required>Metode pembayaran</Label>
                            <select id="payment" v-model="payment" required class="h-9 w-full rounded-md border bg-background px-3 text-sm">
                            <option value="" disabled>Pilih metode pembayaran</option>
                            <option v-for="method in methods" :key="method.code" :value="method.code">{{ method.name }}</option>
                            </select>
                            <p class="text-xs text-muted-foreground">Pencatatan pelunasan langsung, bukan payment gateway.</p>
                            </div>
                            <p v-else-if="validDiscount && total === 0" class="text-xs text-muted-foreground">Metode pembayaran tidak diperlukan jika total Rp0.</p>
                        </fieldset>
                        <div class="space-y-2 border-y py-3 text-sm">
                        <div class="flex justify-between gap-2">
                        <span>Subtotal</span>
                        <span>{{ rupiah(subtotal) }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                        <span>Diskon</span>
                        <span>{{ validDiscount ? rupiah(discount) : '—' }}</span>
                        </div>
                        <div class="flex flex-wrap justify-between gap-2 text-lg font-semibold">
                        <span>Total</span>
                        <span>{{ validDiscount ? rupiah(total) : '—' }}</span>
                        </div>
                        </div>
                        <div class="space-y-2 rounded-md bg-muted/50 p-3 text-sm">
                        <h3 class="font-medium">Kebijakan denda</h3>
                        <p v-if="configLoading">Memuat pengaturan…</p>
                        <p v-else-if="configError" class="text-destructive">{{ configError }}</p>
                        <template v-else-if="policy">
                        <p v-if="policy.late_fee_enabled">{{ rupiah(policy.late_fee_rate) }} / {{ policy.late_fee_mode === 'item' ? 'unit barang' : 'transaksi' }} / hari terlambat</p>
                        <p v-else>Denda keterlambatan nonaktif.</p>
                        <p class="text-xs text-muted-foreground">Versi {{ policy.revision }} · Denda belum termasuk total sewa.</p>
                        </template>
                        <Button type="button" size="sm" variant="outline" :disabled="locked || configLoading" @click="loadConfig">Muat ulang pengaturan</Button>
                        </div>
                        <Button type="button" class="w-full" :disabled="!canSubmit" @click="confirm = true">{{ processing ? 'Menyimpan…' : 'Simpan transaksi' }}</Button>
                        <p v-if="!canSubmit && !locked" class="text-xs text-muted-foreground">Lengkapi customer, barang, tanggal, harga, dan pembayaran (jika berbayar).</p>
                    </section>
                </div>
            </div>
        </template>
        <Dialog v-model:open="confirm">
        <DialogContent>
        <DialogHeader>
        <DialogTitle>Konfirmasi penyewaan</DialogTitle>
        <DialogDescription>Pastikan pembayaran diterima (jika berbayar) dan informasi berikut sudah benar. Stok akan langsung dialokasikan.</DialogDescription>
        </DialogHeader>
        <div class="space-y-2 text-sm">
        <p>{{ customer?.name }} · {{ customer?.phone }}</p>
        <p>{{ pickup }} sampai {{ due }} · {{ days }} hari</p>
        <p>{{ cart.reduce((n, l) => n + l.quantity, 0) }} unit barang</p>
        <p class="text-lg font-semibold">{{ rupiah(total) }}</p>
        </div>
        <DialogFooter>
        <Button type="button" variant="outline" @click="confirm = false">Batal</Button>
        <Button type="button" :disabled="!canSubmit" @click="checkout">Konfirmasi & simpan</Button>
        </DialogFooter>
        </DialogContent>
        </Dialog>
    </div>
</template>
