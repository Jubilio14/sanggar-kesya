import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { initializePwaInstall } from '@/composables/usePwaInstall';
import AccountLayout from '@/layouts/AccountLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import PosLayout from '@/layouts/PosLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

initializePwaInstall();

void createInertiaApp({
    defaults: {
        visitOptions: (_href, options) => ({
            ...options,
            headers: {
                ...options.headers,
                'X-Kesya-Session-Context': document.querySelector<HTMLMetaElement>('meta[name="kesya-session-context"]')?.content ?? '',
            },
        }),
    },
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AccountLayout, SettingsLayout];
            case name.startsWith('pos/'):
                return PosLayout;
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#784356',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// Installable online-first shell; authenticated data is never cached by the worker.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker.register('/sw.js').catch((error) => console.warn('PWA registration failed', error));
    });
}
