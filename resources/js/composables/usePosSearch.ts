import { onScopeDispose, ref, shallowRef, watch } from 'vue';
import { errorText, posApi } from '@/lib/posApi';
import type { PageMeta } from '@/lib/pagination';

type SearchPage<T> = PageMeta & { items: T[] };
export function usePosSearch<T>(url: string) {
    const search = ref('');
    const results = shallowRef<T[]>([]);
    const loading = ref(false);
    const error = ref('');
    const page = ref(1);
    const perPage = ref(25);
    const meta = shallowRef<PageMeta>({ total: 0, current_page: 1, last_page: 1, per_page: 25, from: null, to: null });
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
            const query = new URLSearchParams({ search: search.value.trim(), paginate: '1', page: String(page.value), per_page: String(perPage.value) });
            const result = await posApi<SearchPage<T>>(`${url}?${query}`, undefined, controller.signal);
            if (current !== generation) return;
            if (page.value > result.last_page) {
                page.value = Math.max(1, result.last_page);
                void load();
                return;
            }
            results.value = result.items;
            meta.value = result;
        } catch (err) {
            if (current === generation) { results.value = []; error.value = errorText(err); }
        } finally {
            if (current === generation) loading.value = false;
        }
    }
    function go(number: number, size: number) {
        if (loading.value) return;
        const changed = perPage.value !== size;
        page.value = changed ? 1 : number;
        perPage.value = size;
        void load();
    }
    watch(search, () => {
        clearTimeout(timer);
        controller?.abort();
        generation++;
        page.value = 1;
        results.value = [];
        loading.value = true;
        error.value = '';
        timer = setTimeout(() => void load(), 300);
    });
    onScopeDispose(() => { generation++; clearTimeout(timer); controller?.abort(); });
    void load();
    return { search, results, loading, error, load, meta, go };
}
