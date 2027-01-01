<script setup lang="ts">
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import PageControls from '@/components/shared/PageControls.vue';
import { POS_PAGE_SIZES } from '@/lib/pagination';
import { Search, UserRound, UserRoundPlus } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PosCustomerDialog from './PosCustomerDialog.vue';
import { usePosSearch } from '@/composables/usePosSearch';
import { institutionLabel, type Customer } from '@/lib/rentalPos';
import { index } from '@/routes/pos/customers';
defineProps<{ selected: Customer | null; disabled: boolean }>();
const emit = defineEmits<{ select: [customer: Customer | null] }>();
const { search, results, loading, error, load, meta, go } = usePosSearch<Customer>(index().url);
const open = ref(false);
function created(customer: Customer) { emit('select', customer); void load(); }
function searchAfterUncertain(phone: string) { emit('select', null); search.value = phone; void load(); }
</script>
<template>
    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
        <Label required for="pos-customer-search" class="text-base font-semibold">Pelanggan</Label>
        <Button type="button" size="sm" variant="outline" :disabled="disabled" @click="open = true"><UserRoundPlus class="size-4" /> Tambah pelanggan</Button>
        </div>
        <div v-if="selected" class="flex flex-wrap items-center gap-3 rounded-lg border bg-accent/50 p-3">
            <span class="kesya-icon-tile"><UserRound class="size-5" /></span><div class="min-w-0 flex-1"><p class="break-words font-medium">{{ selected.name }}</p><p class="text-sm text-muted-foreground">{{ selected.phone }}</p><p v-if="institutionLabel(selected)" class="text-xs text-muted-foreground">{{ institutionLabel(selected) }}</p></div>
            <Button type="button" size="sm" variant="outline" :disabled="disabled" @click="emit('select', null)">Ganti</Button>
        </div>
        <template v-else>
            <div class="relative"><Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><Input id="pos-customer-search" v-model="search" class="pl-9" maxlength="160" aria-label="Cari pelanggan" placeholder="Cari nama, HP, instansi…" :disabled="disabled" /></div>
            <p v-if="loading" role="status" class="text-sm text-muted-foreground">Memuat pelanggan…</p>
            <div v-else-if="error" role="alert" class="space-y-2 text-sm"><p>{{ error }}</p><Button type="button" variant="outline" size="sm" @click="load">Coba lagi</Button></div>
            <p v-else-if="!results.length" class="text-sm text-muted-foreground">Pelanggan tidak ditemukan. Tambahkan jika belum terdaftar.</p>
            <ScrollRegion v-else label="Hasil pelanggan" viewport-class="max-h-[min(30dvh,17rem)]" :reset-key="meta.current_page + ':' + meta.per_page + ':' + search" class="rounded-lg border"><div class="divide-y">
                <button v-for="customer in results" :key="customer.ulid" type="button" :disabled="disabled" class="block w-full p-3 text-left hover:bg-muted disabled:opacity-50" @click="emit('select', customer)">
                <span class="block break-words text-sm font-medium">{{ customer.name }}</span>
                <span class="text-xs text-muted-foreground">{{ customer.phone }}<span v-if="institutionLabel(customer)"> · {{ institutionLabel(customer) }}</span></span></button>
            </div></ScrollRegion>
            <PageControls v-if="!error" :page="meta" label="pelanggan" :sizes="POS_PAGE_SIZES" :disabled="loading || disabled" local compact @change="go" />
        </template>
        <PosCustomerDialog v-model:open="open" :seed="search" @created="created" @uncertain="searchAfterUncertain" />
    </section>
</template>
