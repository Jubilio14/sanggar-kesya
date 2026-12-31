<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Ellipsis, History, Pencil } from '@lucide/vue';
import { ref } from 'vue';
import { DropdownMenu, DropdownMenuTrigger, DropdownMenuContent, DropdownMenuItem } from '@/components/ui/dropdown-menu';
import * as productsRoutes from '@/routes/admin/products';

const props = defineProps<{ product: { ulid: string; name: string } }>();
const emit = defineEmits<{ edit: [trigger: HTMLButtonElement | null] }>();
const trigger = ref<HTMLButtonElement | null>(null);
let editing = false;

function edit() {
    editing = true;
    emit('edit', trigger.value);
}

function closeAutoFocus(event: Event) {
    // Let the dialog take focus instead of returning to the closed menu.
    if (editing) event.preventDefault();
    editing = false;
}
</script>

<template>
    <DropdownMenu :modal="false">
        <DropdownMenuTrigger as-child>
            <button ref="trigger" type="button" :aria-label="'Aksi untuk ' + props.product.name"
                class="inline-flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground outline-none hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring data-[state=open]:bg-accent">
                <Ellipsis class="size-5" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-40" @close-auto-focus="closeAutoFocus">
            <DropdownMenuItem class="cursor-pointer" @select="edit">
                <Pencil aria-hidden="true" /> Edit barang
            </DropdownMenuItem>
            <DropdownMenuItem as-child class="cursor-pointer">
                <Link :href="productsRoutes.history({ product: props.product.ulid })">
                    <History aria-hidden="true" /> Riwayat
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
