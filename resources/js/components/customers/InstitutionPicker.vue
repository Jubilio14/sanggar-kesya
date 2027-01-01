<script setup lang="ts">
import { computed, ref } from 'vue';
import { Building2, Plus } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PageControls from '@/components/shared/PageControls.vue';
import { POS_PAGE_SIZES } from '@/lib/pagination';
import { usePosSearch } from '@/composables/usePosSearch';
import { posApi, errorText, PosApiError } from '@/lib/posApi';
import { institutionLabel, type Affiliation, type Institution, type InstitutionGroup } from '@/lib/rentalPos';

defineProps<{ disabled?: boolean }>();
const model = defineModel<Affiliation>({ required: true });
const expanded = ref(false), chosen = ref<Institution | null>(null);
const creating = ref<'institution' | 'group' | null>(null), name = ref(''), busy = ref(false), message = ref('');
const { search, results, loading, error, meta, go, load } = usePosSearch<Institution>('/pos/institutions');
const selected = computed(() => chosen.value?.ulid === model.value.institution_ulid ? chosen.value : results.value.find(i => i.ulid === model.value.institution_ulid) ?? null);
function selectInstitution(i: Institution) {
    chosen.value = i;
    model.value = { institution_ulid: i.ulid, institution_name: i.name, institution_group_ulid: null, institution_group_name: null };
    expanded.value = false; creating.value = null;
}
function selectGroup(id: string) {
    const group = selected.value?.groups.find(g => g.ulid === id);
    model.value = { ...model.value, institution_group_ulid: group?.ulid ?? null, institution_group_name: group?.name ?? null };
}
function clear() { model.value = {}; chosen.value = null; expanded.value = false; creating.value = null; }
function start(type: 'institution' | 'group') { creating.value = type; name.value = ''; message.value = ''; }
async function save() {
    if (busy.value || !name.value.trim() || !creating.value) return;
    busy.value = true; message.value = '';
    try {
        if (creating.value === 'institution') {
            selectInstitution(await posApi<Institution>('/pos/institutions', { name: name.value.trim() }));
        } else if (selected.value) {
            const root = selected.value;
            const group = await posApi<InstitutionGroup>('/pos/institutions/' + root.ulid + '/groups', { name: name.value.trim() });
            chosen.value = { ...root, groups: [...root.groups, group].sort((a,b) => a.name.localeCompare(b.name)) };
            selectGroup(group.ulid);
        }
        creating.value = null; void load();
    } catch (e) {
        message.value = e instanceof PosApiError ? Object.values(e.errors).flat().join(' ') || errorText(e) : errorText(e);
    } finally { busy.value = false; }
}
</script>
<template>
    <section class="space-y-2 rounded-lg border p-3">
        <div class="flex items-center justify-between gap-2">
            <Label class="flex items-center gap-2"><Building2 class="size-4" /> Instansi <span class="font-normal text-muted-foreground">(opsional)</span></Label>
            <Button v-if="model.institution_ulid" type="button" variant="ghost" size="sm" :disabled="disabled || busy" @click="clear">Hapus</Button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <p class="min-w-0 flex-1 break-words text-sm" :class="model.institution_ulid ? 'font-medium' : 'text-muted-foreground'">{{ institutionLabel(model) || 'Perorangan / tanpa instansi' }}</p>
            <Button type="button" variant="outline" size="sm" :disabled="disabled || busy" @click="expanded = !expanded; creating = null; if (expanded && model.institution_name) search = model.institution_name">{{ expanded ? 'Tutup' : model.institution_ulid ? 'Ganti' : 'Pilih instansi' }}</Button>
        </div>
        <template v-if="expanded">
            <Input v-model="search" placeholder="Cari instansi atau unit…" maxlength="160" :disabled="disabled || busy" />
            <p v-if="loading" class="text-xs text-muted-foreground">Memuat…</p>
            <p v-else-if="error" class="text-sm text-destructive">{{ error }}</p>
            <div v-else class="max-h-36 divide-y overflow-y-auto rounded-md border">
                <button v-for="i in results" :key="i.ulid" type="button" :disabled="disabled || busy" class="block w-full p-2 text-left text-sm hover:bg-muted" @click="selectInstitution(i)">{{ i.name }}</button>
                <p v-if="!results.length" class="p-2 text-xs text-muted-foreground">Instansi tidak ditemukan.</p>
            </div>
            <PageControls v-if="!error" :page="meta" label="instansi" :sizes="POS_PAGE_SIZES" :disabled="loading || disabled || busy" local compact @change="go" />
            <Button type="button" variant="outline" size="sm" :disabled="disabled || busy" @click="start('institution')"><Plus class="size-4" /> Tambah instansi</Button>
        </template>
        <template v-if="model.institution_ulid && selected && !expanded">
            <Label>Unit / bagian (opsional)</Label>
            <select :value="model.institution_group_ulid ?? ''" class="h-10 w-full rounded-md border bg-background px-3 text-sm" :disabled="disabled || busy" @change="selectGroup(($event.target as HTMLSelectElement).value)">
                <option value="">Tanpa unit / bagian</option>
                <option v-for="g in selected.groups.filter(g => g.is_active)" :key="g.ulid" :value="g.ulid">{{ g.name }}</option>
            </select>
            <Button type="button" variant="outline" size="sm" :disabled="disabled || busy" @click="start('group')"><Plus class="size-4" /> Tambah unit</Button>
        </template>
        <div v-if="creating" class="space-y-2 rounded-md bg-muted p-3">
            <Label>{{ creating === 'institution' ? 'Nama instansi' : 'Nama unit / bagian' }}</Label>
            <Input v-model="name" maxlength="160" :placeholder="creating === 'institution' ? 'Contoh: SMA 2' : 'Contoh: 10B, Divisi Umum'" :disabled="busy || disabled" @keydown.enter.prevent="save" />
            <p v-if="message" role="alert" class="text-xs text-destructive">{{ message }}</p>
            <div class="flex justify-end gap-2"><Button type="button" size="sm" variant="outline" :disabled="busy" @click="creating = null">Batal</Button><Button type="button" size="sm" :disabled="busy || disabled || !name.trim()" @click="save">Simpan</Button></div>
        </div>
    </section>
</template>
