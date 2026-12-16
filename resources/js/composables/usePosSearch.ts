import { onScopeDispose, ref, shallowRef, watch } from 'vue';
import { errorText, posApi } from '@/lib/posApi';

export function usePosSearch<T>(url: string) {
    const search = ref('');
    const results = shallowRef<T[]>([]);
    const loading = ref(false);
    const error = ref('');
    let timer: ReturnType<typeof setTimeout> | undefined;
    let controller: AbortController | undefined;
    let generation = 0;
    async function load() {
        clearTimeout(timer);
        controller?.abort();
        const current = ++generation;
        controller = new AbortController();
        loading.value = true;
        error.value = '';
        try {
            const rows = await posApi<T[]>(`${url}?${new URLSearchParams({ search: search.value.trim() })}`, undefined, controller.signal);
            if (current === generation) results.value = rows;
        } catch (err) {
            if (current === generation) { results.value = []; error.value = errorText(err); }
        } finally {
            if (current === generation) loading.value = false;
        }
    }
    watch(search, () => {
        clearTimeout(timer);
        controller?.abort();
        generation++;
        results.value = [];
        loading.value = true;
        error.value = '';
        timer = setTimeout(() => void load(), 300);
    });
    onScopeDispose(() => { generation++; clearTimeout(timer); controller?.abort(); });
    void load();
    return { search, results, loading, error, load };
}
