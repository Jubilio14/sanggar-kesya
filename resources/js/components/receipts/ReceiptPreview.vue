<script setup lang="ts">
export type ReceiptRow = { label: string; value: string; emphasis?: boolean };
export type ReceiptVisual = { details: ReceiptRow[]; items: { name: string; notes: string | null; calculation: string; amount: string }[]; summary: ReceiptRow[] };
export type ReceiptSettings = { store_name: string; store_address: string; store_phone: string; footer: string; body: string; paper_width: number; font_size: number; alignment: 'left' | 'center'; layout_mode: 'visual' | 'text'; revision: number };
defineProps<{ settings: ReceiptSettings; visual: ReceiptVisual; text: string }>();
</script>

<template>
    <article class="kesya-receipt mx-auto shadow-md" :style="{ width: settings.paper_width + 'mm', fontSize: settings.font_size + 'px' }" aria-label="Pratinjau nota">
        <template v-if="settings.layout_mode === 'visual'">
            <header class="receipt-brand">
                <img class="receipt-logo" src="/images/kesya-logo.png" alt="" />
                <h2 class="receipt-name">{{ settings.store_name || 'Sanggar Kesya' }}</h2>
                <p v-if="settings.store_address" class="receipt-contact">{{ settings.store_address }}</p>
                <p v-if="settings.store_phone" class="receipt-contact">{{ settings.store_phone }}</p>
                <p class="receipt-title">NOTA PENYEWAAN</p>
            </header>
            <section class="receipt-section receipt-details">
                <div v-for="row in visual.details" :key="row.label" class="receipt-pair"><span>{{ row.label }}</span><span>{{ row.value }}</span></div>
            </section>
            <section class="receipt-section">
                <div v-for="(item, i) in visual.items" :key="i" class="receipt-item">
                    <p class="receipt-item-name">{{ i + 1 }}. {{ item.name }}</p>
                    <p v-if="item.notes" class="receipt-note">Catatan: {{ item.notes }}</p>
                    <div class="receipt-pair"><span>{{ item.calculation }}</span><span>{{ item.amount }}</span></div>
                </div>
            </section>
            <section class="receipt-section">
                <div v-for="row in visual.summary" :key="row.label" class="receipt-pair" :class="{'receipt-total': row.emphasis}"><span>{{ row.label }}</span><span>{{ row.value }}</span></div>
            </section>
            <p v-if="settings.footer" class="receipt-footer">{{ settings.footer }}</p>
        </template>
        <pre v-else class="receipt-legacy" :style="{ textAlign: settings.alignment }">{{ text }}</pre>
    </article>
</template>
