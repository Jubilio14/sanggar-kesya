<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ArrowLeft, Pencil, UserRound, UserRoundCheck, UserRoundX } from '@lucide/vue';
import { getInitials } from '@/composables/useInitials';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import CustomerRentalList from '@/components/customers/CustomerRentalList.vue';
import type { HistoryEntry, Pagination, RentalSummary } from '@/lib/rentalManagement';
import CustomerHistoryDialog from '@/components/customers/CustomerHistoryDialog.vue';
import CustomerFormDialog from '@/components/customers/CustomerFormDialog.vue';
import { dashboard } from '@/routes/admin';
import { index, status } from '@/routes/admin/customers';

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin Panel', href: dashboard() }, { title: 'Pelanggan', href: index() }] } });
import { institutionLabel, type Affiliation } from '@/lib/rentalPos';
type Customer = Affiliation & { ulid: string; name: string; phone: string; address: string | null; notes: string | null; is_active: boolean };
const props = defineProps<{ customer: Customer; rentals: Pagination<RentalSummary>; histories: Pagination<HistoryEntry> }>();
const editOpen = ref(false);
const statusOpen = ref(false);
const form = useForm({ is_active: true, reason: '' });
function openStatus() {
    form.reset();
    form.clearErrors();
    form.is_active = !props.customer.is_active;
    statusOpen.value = true;
}
function closeStatus(open: boolean) {
    if (!open && !form.processing) statusOpen.value = false;
}
function submitStatus() {
    if (form.processing) return;
    form.patch(status({ customer: props.customer.ulid }).url, {
        preserveScroll: true,
        onSuccess: () => { statusOpen.value = false; },
        onError: () => toast.error('Status belum dapat diubah. Periksa pesan validasi.'),
    });
}
</script>

<template>
    <Head :title="`Pelanggan — ${customer.name}`" />
    <main class="min-w-0 space-y-5 p-4 sm:p-6 @container">
        <Link :href="index()" class="inline-flex min-h-9 items-center gap-2 rounded-sm text-sm font-medium text-muted-foreground hover:text-primary focus-visible:ring-2 focus-visible:ring-ring">
            <ArrowLeft class="size-4" aria-hidden="true" /> Kembali ke pelanggan
        </Link>

        <section aria-labelledby="customer-name-title" class="min-w-0 overflow-hidden rounded-xl border bg-card">
            <header class="flex flex-wrap items-center justify-between gap-4 border-b px-4 py-5 sm:px-5">
                <div class="flex min-w-0 flex-[1_1_14rem] items-center gap-3">
                    <div class="grid size-14 shrink-0 place-items-center rounded-full bg-accent text-xl font-semibold text-accent-foreground" aria-hidden="true">
                        <span v-if="getInitials(customer.name)">{{ getInitials(customer.name) }}</span>
                        <UserRound v-else class="size-6" />
                    </div>
                    <div class="min-w-0">
                        <h1 id="customer-name-title" class="text-xl font-semibold [overflow-wrap:anywhere]">{{ customer.name }}</h1>
                        <span class="mt-1.5 inline-flex items-center gap-1.5 text-sm font-medium"
                            :class="customer.is_active ? 'text-green-700 dark:text-green-400' : 'text-muted-foreground'">
                            <span class="size-2 shrink-0 rounded-full bg-current" aria-hidden="true" />
                            {{ customer.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                </div>
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <CustomerHistoryDialog :histories="histories" />
                    <Button type="button" @click="editOpen = true"><Pencil class="size-4" aria-hidden="true" /> Edit identitas</Button>
                    <Button type="button" variant="outline" :class="customer.is_active ? 'text-destructive' : 'text-primary'" @click="openStatus">
                        <UserRoundX v-if="customer.is_active" class="size-4" aria-hidden="true" />
                        <UserRoundCheck v-else class="size-4" aria-hidden="true" />
                        {{ customer.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                    </Button>
                </div>
            </header>
            <dl class="grid gap-5 px-4 py-5 sm:px-5 @min-[38rem]:grid-cols-[minmax(0,0.8fr)_minmax(0,1fr)] @min-[54rem]:grid-cols-[minmax(0,0.75fr)_minmax(0,1fr)_minmax(0,1.25fr)]">
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-muted-foreground">Nomor HP</dt>
                    <dd class="mt-1.5 font-medium tabular-nums [overflow-wrap:anywhere]">{{ customer.phone }}</dd><dt class="mt-3 text-sm text-muted-foreground">Instansi / unit</dt><dd class="mt-1.5 font-medium">{{ institutionLabel(customer) || 'Perorangan' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-muted-foreground">Alamat</dt>
                    <dd class="mt-1.5 text-sm whitespace-pre-wrap [overflow-wrap:anywhere]">{{ customer.address || '—' }}</dd>
                </div>
                <div class="min-w-0 @min-[38rem]:col-span-2 @min-[54rem]:col-span-1">
                    <dt class="text-xs font-medium text-muted-foreground">Catatan</dt>
                    <dd class="mt-1.5 text-sm whitespace-pre-wrap [overflow-wrap:anywhere]">{{ customer.notes || '—' }}</dd>
                </div>
            </dl>
        </section>

        <CustomerRentalList :rentals="rentals" />
    </main>
    <CustomerFormDialog v-model:open="editOpen" :customer="customer" />
    <Dialog :open="statusOpen" @update:open="closeStatus">
        <DialogContent class="max-h-[85dvh] overflow-y-auto" :show-close-button="!form.processing">
            <DialogHeader>
                <DialogTitle>{{ form.is_active ? 'Aktifkan pelanggan?' : 'Nonaktifkan pelanggan?' }}</DialogTitle>
                <DialogDescription>Data dan riwayat pelanggan tetap tersimpan.</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="submitStatus">
                <div class="grid gap-2">
                    <Label for="customer-status-reason">Catatan (opsional)</Label>
                    <textarea id="customer-status-reason" v-model="form.reason" maxlength="500" rows="3" class="w-full rounded-md border bg-background p-2 text-sm" />
                    <InputError :message="form.errors.reason" />
                    <InputError :message="form.errors.is_active" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="form.processing" @click="closeStatus(false)">Batal</Button>
                    <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Menyimpan…' : 'Konfirmasi' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
