<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PosCustomerDialog from './PosCustomerDialog.vue';
import { usePosSearch } from '@/composables/usePosSearch';
import type { Customer } from '@/lib/rentalPos';
import { index } from '@/routes/pos/customers';
defineProps<{ selected: Customer | null; disabled: boolean }>();
const emit = defineEmits<{ select: [customer: Customer | null] }>();
const { search, results, loading, error, load } = usePosSearch<Customer>(index().url);
const open = ref(false);
function created(customer: Customer) { emit('select', customer); void load(); }
function searchAfterUncertain(phone: string) { emit('select', null); search.value = phone; void load(); }
</script>
<template>
    <section class="space-y-3 rounded-lg border p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
        <Label required for="pos-customer-search">Customer</Label>
        <Button type="button" size="sm" variant="outline" :disabled="disabled" @click="open = true">+ Tambah customer</Button>
        </div>
        <div v-if="selected" class="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
            <div class="min-w-0"><p class="break-words font-medium">{{ selected.name }}</p><p class="text-sm text-muted-foreground">{{ selected.phone }}</p></div>
            <Button type="button" size="sm" variant="outline" :disabled="disabled" @click="emit('select', null)">Ganti</Button>
        </div>
        <template v-else>
            <Input id="pos-customer-search" v-model="search" maxlength="160" placeholder="Cari nama atau nomor HP…" :disabled="disabled" />
            <p v-if="loading" role="status" class="text-sm text-muted-foreground">Memuat pelanggan…</p>
            <div v-else-if="error" role="alert" class="space-y-2 text-sm"><p>{{ error }}</p><Button type="button" variant="outline" size="sm" @click="load">Coba lagi</Button></div>
            <p v-else-if="!results.length" class="text-sm text-muted-foreground">Customer tidak ditemukan. Tambah customer jika belum terdaftar.</p>
            <div v-else class="max-h-56 space-y-1 overflow-y-auto">
                <button v-for="customer in results" :key="customer.ulid" type="button" :disabled="disabled" class="block w-full rounded border p-2 text-left hover:bg-muted disabled:opacity-50" @click="emit('select', customer)">
                <span class="block break-words text-sm font-medium">{{ customer.name }}</span>
                <span class="text-xs text-muted-foreground">{{ customer.phone }}</span></button>
            </div>
        </template>
        <PosCustomerDialog v-model:open="open" :seed="search" @created="created" @uncertain="searchAfterUncertain" />
    </section>
</template>
