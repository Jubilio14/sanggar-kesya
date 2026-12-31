<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import RentalDetailPanel from './RentalDetailPanel.vue';
import RentalReturnDialog from './RentalReturnDialog.vue';
import RentalSettlementDialog from './RentalSettlementDialog.vue';
import RentalEditDialog from './RentalEditDialog.vue';
import RentalCancelDialog from './RentalCancelDialog.vue';
import type { RentalDetail, RentalDetailMode } from '@/lib/rentalManagement';

const props = withDefaults(defineProps<{ detail: RentalDetail; mode?: RentalDetailMode; standalone?: boolean }>(), { mode: 'detail' });
const emit = defineEmits<{ close: [] }>();
const page = usePage();
const r = computed(() => props.detail.rental);
const superadmin = computed(() => page.props.auth.user.is_superadmin);
const editable = computed(() => superadmin.value && r.value.status === 'active');
const canReturn = computed(() => r.value.status === 'active' && !props.detail.return_block_reason && !!props.detail.late_fee_quote);
type Screen = 'detail' | 'return' | 'settle' | 'edit' | 'cancel' | 'closed';
const screen = ref<Screen>(props.mode === 'return' && canReturn.value && !props.standalone ? 'return' : 'detail');
const visitedDetail = ref(screen.value === 'detail');
function showDetail() { visitedDetail.value = true; screen.value = 'detail'; }
function close() { screen.value = 'closed'; emit('close'); }
function action(next: Exclude<Screen, 'detail' | 'closed'>) { screen.value = next; }
function actionState(next: Screen, value: boolean) {
    if (value || screen.value !== next) return;
    if (visitedDetail.value || props.standalone) showDetail();
    else close();
}
watch(() => props.mode, value => {
    if (props.standalone) return;
    if (value === 'return' && canReturn.value) { visitedDetail.value = false; screen.value = 'return'; }
    else showDetail();
});
</script>
<template>
    <RentalDetailPanel v-if="standalone" :detail="detail" :can-return="canReturn" @action="action" />
    <Dialog v-else :open="screen === 'detail'" @update:open="v => { if (!v && screen === 'detail') close() }">
        <DialogContent class="flex max-h-[92dvh] flex-col overflow-hidden sm:max-w-3xl">
            <DialogHeader class="shrink-0 pr-6"><DialogTitle>Detail transaksi</DialogTitle><DialogDescription>{{ r.receipt_number }}</DialogDescription></DialogHeader>
            <RentalDetailPanel :detail="detail" :can-return="canReturn" @action="action" />
        </DialogContent>
    </Dialog>
    <RentalReturnDialog v-if="canReturn && detail.late_fee_quote" :open="screen === 'return'" :rental="r" :quote="detail.late_fee_quote" :payment-methods="detail.payment_methods" :can-waive="superadmin" :show-detail-link="!standalone" @details="showDetail" @update:open="v => actionState('return', v)" />
    <RentalSettlementDialog v-if="r.status === 'active' && r.balance_due > 0" :open="screen === 'settle'" :rental="r" :payment-methods="detail.payment_methods" @update:open="v => actionState('settle', v)" />
    <RentalEditDialog v-if="editable && r.pricing_mode === 'daily'" :open="screen === 'edit'" :rental="r" :current-daily-rate="detail.current_daily_rate" :payment-methods="detail.payment_methods" @update:open="v => actionState('edit', v)" />
    <RentalCancelDialog v-if="editable" :open="screen === 'cancel'" :rental="r" @update:open="v => actionState('cancel', v)" />
</template>
