import { router, usePage } from "@inertiajs/vue3";
import { onScopeDispose, watch, type Ref } from "vue";

export function useAutoFilter<T extends Record<string, string>>(
    url: string,
    filters: Ref<T>,
    delay = 300,
) {
    const page = usePage();
    let timer: ReturnType<typeof setTimeout> | undefined;
    let cancel: (() => void) | undefined;
    let revision = 0;

    function stopPending() {
        revision++;
        clearTimeout(timer);
        const previous = cancel;
        cancel = undefined;
        previous?.();
    }

    watch(
        filters,
        () => {
            stopPending();
            const current = revision;
            timer = setTimeout(() => {
                if (current !== revision) return;
                router.get(
                    url,
                    { ...filters.value, per_page: new URL(page.url, "https://local.invalid").searchParams.get("per_page") ?? 25 },
                    {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                        onCancelToken: (token) => {
                            if (current !== revision) token.cancel();
                            else cancel = () => token.cancel();
                        },
                        onFinish: () => {
                            if (current === revision) cancel = undefined;
                        },
                    },
                );
            }, delay);
        },
        { deep: true },
    );

    onScopeDispose(stopPending);
    return stopPending;
}
