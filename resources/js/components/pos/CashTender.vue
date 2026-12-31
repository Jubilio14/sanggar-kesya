<script setup lang="ts">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';
import { cashQuote, rupiah } from '@/lib/rentalPos';

const props = defineProps<{ id: string; amount: number; disabled?: boolean }>();
const model = defineModel<number | string>({ required: true });
const quote = computed(() => cashQuote(props.amount, model.value));
</script>

<template>
    <div class="space-y-3 rounded-xl border bg-card p-3 text-sm">
        <div class="space-y-1.5">
            <div class="flex items-center justify-between gap-2">
                <Label :for="id" required>Uang diberikan (Rp)</Label>
                <Button type="button" size="sm" variant="outline" :disabled="disabled" @click="model = amount">Uang pas</Button>
            </div>
            <Input :id="id" v-model="model" type="number" inputmode="numeric" :min="amount" :max="1e12" step="1" :disabled="disabled" placeholder="Nominal uang tunai" />
            <p v-if="model !== '' && !quote.valid" class="text-xs text-destructive">Uang tunai harus minimal {{ rupiah(amount) }} dalam rupiah bulat.</p>
        </div>
        <div class="flex items-center justify-between gap-2 border-t pt-3">
            <span class="font-medium">Kembalian</span>
            <strong class="text-lg tabular-nums text-green-700 dark:text-green-400" aria-live="polite">{{ quote.valid ? rupiah(quote.change) : '—' }}</strong>
        </div>
    </div>
</template>
