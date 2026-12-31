<script setup lang="ts">
import { computed } from 'vue';
import { History } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import PageControls from '@/components/shared/PageControls.vue';
import ScrollRegion from '@/components/shared/ScrollRegion.vue';
import type { HistoryEntry, Pagination } from '@/lib/rentalManagement';
import { customerHistoryAction, customerHistoryChanges, formatCustomerHistoryDate } from '@/lib/customerPresentation';

const props = defineProps<{ histories: Pagination<HistoryEntry> }>();
const entries = computed(() => props.histories.data.map(entry => ({
    ...entry, changes: customerHistoryChanges(entry),
})));
const scrollKey = computed(() => [
    props.histories.current_page, props.histories.per_page, props.histories.data[0]?.id,
].join(':'));
</script>

<template>
    <Dialog>
        <DialogTrigger as-child>
            <Button type="button" variant="outline">
                <History class="size-4" aria-hidden="true" /> Riwayat perubahan ({{ histories.total }})
            </Button>
        </DialogTrigger>
        <DialogContent class="flex max-h-[min(88dvh,46rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-3xl sm:p-0">
            <DialogHeader class="shrink-0 border-b px-4 py-4 pr-12 text-left sm:px-6 sm:pr-12">
                <DialogTitle>Riwayat perubahan</DialogTitle>
                <DialogDescription>Perubahan identitas dan status pelanggan.</DialogDescription>
            </DialogHeader>

            <ScrollRegion label="Riwayat perubahan pelanggan" :reset-key="scrollKey"
                viewport-class="max-h-none flex-1" class="min-h-0 flex-1">
                <div v-if="entries.length" class="divide-y">
                    <article v-for="entry in entries" :key="entry.id" class="space-y-3 px-4 py-4 sm:px-6">
                        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                            <div class="min-w-0">
                                <h3 class="text-sm font-semibold [overflow-wrap:anywhere]">{{ customerHistoryAction(entry.action) }}</h3>
                                <p class="mt-1 text-xs text-muted-foreground [overflow-wrap:anywhere]">{{ entry.actor.name }} (@{{ entry.actor.username }})</p>
                            </div>
                            <time :datetime="entry.created_at || undefined" class="text-xs text-muted-foreground">{{ formatCustomerHistoryDate(entry.created_at) }}</time>
                        </div>
                        <p v-if="entry.reason" class="rounded-md bg-muted/60 px-3 py-2 text-sm whitespace-pre-wrap [overflow-wrap:anywhere]">
                            <span class="font-medium">Alasan: </span>{{ entry.reason }}
                        </p>
                        <div v-if="entry.changes.length" class="overflow-hidden rounded-lg border">
                            <div class="grid grid-cols-2 gap-3 bg-muted/60 px-3 py-2 text-xs font-medium text-muted-foreground sm:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_minmax(0,1.5fr)]">
                                <span class="hidden sm:block">Field</span><span>Sebelum</span><span>Sesudah</span>
                            </div>
                            <div v-for="change in entry.changes" :key="change.key"
                                class="grid grid-cols-2 gap-x-3 gap-y-1 border-t px-3 py-2.5 text-sm sm:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_minmax(0,1.5fr)]">
                                <p class="col-span-2 min-w-0 font-medium sm:col-span-1">{{ change.label }}</p>
                                <p class="min-w-0 whitespace-pre-wrap text-muted-foreground [overflow-wrap:anywhere]">{{ change.before }}</p>
                                <p class="min-w-0 whitespace-pre-wrap [overflow-wrap:anywhere]">{{ change.after }}</p>
                            </div>
                        </div>
                    </article>
                </div>
                <p v-else class="px-4 py-8 text-center text-sm text-muted-foreground">
                    {{ histories.total ? 'Tidak ada riwayat pada halaman ini.' : 'Belum ada riwayat perubahan.' }}
                </p>
            </ScrollRegion>
            <div class="shrink-0 border-t px-4 py-2 sm:px-6">
                <PageControls :page="histories" label="riwayat" page-key="history_page" compact />
            </div>
        </DialogContent>
    </Dialog>
</template>
