<script setup lang="ts">
import { LoaderCircle, Printer } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { receipt } from '@/routes/pos/rentals';
import { prefersBle, printReceipt } from '@/lib/receipt-print.js';

const props = withDefaults(defineProps<{
    rental: string;
    automatic?: boolean;
    variant?: 'default' | 'outline';
    size?: 'default' | 'sm';
}>(), { variant: 'default', size: 'default' });
const busy = ref(false);
const abort = new AbortController();
async function run(automatic = false, system = false) {
    if (busy.value || abort.signal.aborted) return;
    busy.value = true;
    const reference = props.rental;
    const href = receipt({ rental: reference }).url;
    let ble = false;
    try {
        ble = !system && prefersBle();
        const result = await printReceipt(href, reference, { automatic, system, signal: abort.signal });
        if (abort.signal.aborted) return;
        if (result === 'connect-needed') toast.info('Klik Cetak nota untuk menghubungkan printer BLE pertama kali.');
        if (result === 'ble-sent') toast.success('Nota dikirim ke printer. Periksa hasil cetaknya.');
    } catch (error) {
        if (abort.signal.aborted) return;
        const message = error instanceof TypeError ? 'Nota gagal dimuat. Periksa koneksi dan coba lagi.' : error instanceof Error ? error.message : 'Cetak nota gagal.';
        toast.error(message, {
            action: ble
                ? { label: 'Cetak sistem', onClick: () => { if (props.rental === reference) void run(false, true); } }
                : { label: 'Pratinjau', onClick: () => { if (!abort.signal.aborted) window.open(href, '_blank', 'noopener,noreferrer'); } },
        });
    } finally { busy.value = false; }
}
onMounted(() => {
    if (props.automatic) void run(true);
});
onBeforeUnmount(() => abort.abort());
</script>

<template>
    <Button type="button" :variant="variant" :size="size" :disabled="busy" :aria-busy="busy" @click="run()">
        <LoaderCircle v-if="busy" class="size-4 animate-spin" />
        <Printer v-else class="size-4" />
        {{ busy ? 'Menyiapkan nota…' : 'Cetak nota' }}
    </Button>
</template>
