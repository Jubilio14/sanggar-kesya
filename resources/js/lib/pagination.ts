export type PageMeta = {
    total: number;
    current_page: number;
    last_page: number;
    per_page: number;
    from: number | null;
    to: number | null;
};
export const PAGE_SIZES = [10, 20, 25, 50, 100] as const;
export const POS_PAGE_SIZES = [10, 25, 50] as const;
export const statusOptions = [
    { value: '', label: 'Semua status' },
    { value: 'active', label: 'Aktif' },
    { value: 'inactive', label: 'Nonaktif' },
];

export function pageNumbers(current: number, last: number): (number | string)[] {
    const pages = [...new Set([1, current - 1, current, current + 1, last])].filter(p => p >= 1 && p <= last).sort((a, b) => a - b);
    return pages.flatMap((p, i) => i > 0 && p - pages[i - 1] > 1 ? ['gap-' + p, p] : [p]);
}
export function pageUrl(url: string, pageNumber: number, size: number, pageKey = 'page'): string {
    const parsed = new URL(url, 'https://local.invalid');
    const sizeKey = pageKey === 'page' ? 'per_page' : pageKey.replace(/_page$/, '_per_page');
    parsed.searchParams.set(pageKey, String(pageNumber));
    parsed.searchParams.set(sizeKey, String(size));
    return parsed.pathname + parsed.search;
}
