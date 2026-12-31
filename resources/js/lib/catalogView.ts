export type CatalogViewMode = 'grid' | 'list';

const VIEW_KEY = 'kesya.catalog.view';

type ViewStorage = Pick<Storage, 'getItem' | 'setItem'>;

// Only remember the display preference, not product or transaction data.
// The getter runs inside try/catch: some browsers block access to localStorage.
export function readCatalogView(getStorage: () => ViewStorage = () => window.localStorage): CatalogViewMode {
    try {
        return getStorage().getItem(VIEW_KEY) === 'list' ? 'list' : 'grid';
    } catch {
        return 'grid';
    }
}

export function saveCatalogView(mode: CatalogViewMode, getStorage: () => ViewStorage = () => window.localStorage): void {
    try {
        getStorage().setItem(VIEW_KEY, mode);
    } catch {
        // Keep the current in-memory choice when storage is unavailable.
    }
}
