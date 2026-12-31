<script setup lang="ts">
import { Download } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { usePwaInstall } from '@/composables/usePwaInstall';

const { guideOpen, instructions } = usePwaInstall();
</script>

<template>
    <Dialog v-model:open="guideOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader class="text-left">
                <div class="mb-2 grid size-12 place-items-center rounded-xl bg-accent text-accent-foreground">
                    <Download class="size-6" />
                </div>
                <DialogTitle>Instal Sanggar Kesya</DialogTitle>
                <DialogDescription>Buka aplikasi langsung dari ikon di perangkat, tanpa mengetik alamat web lagi.</DialogDescription>
            </DialogHeader>
            <ol class="list-decimal space-y-2 rounded-xl border bg-muted/40 py-4 pr-4 pl-9 text-sm">
                <li v-for="step in instructions" :key="step">{{ step }}</li>
            </ol>
            <p class="text-xs text-muted-foreground">Transaksi tetap memerlukan koneksi internet.</p>
            <DialogFooter>
                <Button @click="guideOpen = false">Mengerti</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
