import { ref, shallowRef } from 'vue';

type InstallPrompt = Event & {
    prompt: () => Promise<unknown>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

export function installInstructions(userAgent: string, touchPoints: number, secure: boolean) {
    if (!secure) {
        return ['Buka Sanggar Kesya melalui alamat HTTPS resmi terlebih dahulu.', 'Setelah itu, buka menu Instal Aplikasi kembali.'];
    }
    if (/iPhone|iPad|iPod/i.test(userAgent) || (/Macintosh/i.test(userAgent) && touchPoints > 1)) {
        return ['Buka Sanggar Kesya di Safari.', 'Ketuk ikon Bagikan, lalu pilih Tambahkan ke Layar Utama.', 'Ketuk Tambahkan untuk membuka Kesya seperti aplikasi.'];
    }
    if (/Android/i.test(userAgent)) {
        return ['Buka menu browser (⋮), lalu pilih Instal aplikasi atau Tambahkan ke layar utama.', 'Ikuti konfirmasi yang ditampilkan browser.'];
    }
    if (/Macintosh/i.test(userAgent) && /Safari/i.test(userAgent) && !/Chrome|Chromium|Edg|Firefox/i.test(userAgent)) {
        return ['Di Safari, buka menu File, lalu pilih Add to Dock (Tambahkan ke Dock).', 'Konfirmasi untuk menambahkan Sanggar Kesya. Opsi ini tersedia pada Safari/macOS yang mendukung web app.'];
    }
    return ['Buka menu browser atau ikon instal di bilah alamat, lalu pilih Instal Sanggar Kesya (Install app).', 'Jika pilihan tersebut belum tersedia, gunakan Chrome atau Edge versi terbaru dan muat ulang halaman.'];
}

export function createPwaInstall() {
    const installed = ref(false);
    const busy = ref(false);
    const guideOpen = ref(false);
    const instructions = ref<string[]>([]);
    const pending = shallowRef<InstallPrompt | null>(null);
    let initialized = false;

    function initialize(browser: Window, device: Navigator) {
        if (initialized) return;
        initialized = true;
        const mode = browser.matchMedia('(display-mode: standalone)');
        const updateMode = () => {
            installed.value = mode.matches || (device as Navigator & { standalone?: boolean }).standalone === true;
        };
        updateMode();
        if (typeof mode.addEventListener === 'function') mode.addEventListener('change', updateMode);
        else mode.addListener(updateMode);
        instructions.value = installInstructions(device.userAgent, device.maxTouchPoints, browser.isSecureContext);
        browser.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            pending.value = event as InstallPrompt;
        });
        browser.addEventListener('appinstalled', () => {
            installed.value = true;
            pending.value = null;
            guideOpen.value = false;
        });
    }

    async function install() {
        if (installed.value || busy.value) return;
        const event = pending.value;
        if (!event) {
            guideOpen.value = true;
            return;
        }
        pending.value = null; // The browser event can be used only once.
        busy.value = true;
        try {
            // Call synchronously from the menu selection, before the first await.
            await event.prompt();
            const choice = await event.userChoice;
            if (choice.outcome === 'accepted') installed.value = true;
        } catch {
            if (!installed.value) guideOpen.value = true;
        } finally {
            busy.value = false;
        }
    }

    return { installed, busy, guideOpen, instructions, initialize, install };
}

const state = createPwaInstall();

export function initializePwaInstall() {
    state.initialize(window, navigator);
}

export function usePwaInstall() {
    return state;
}
