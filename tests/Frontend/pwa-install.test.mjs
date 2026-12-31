import assert from 'node:assert/strict';
import test from 'node:test';
import { createPwaInstall, installInstructions } from '../../resources/js/composables/usePwaInstall.ts';

function mockBrowser(standalone = false, device = {}) {
    const browser = new EventTarget();
    const mode = new EventTarget();
    mode.matches = standalone;
    browser.matchMedia = () => mode;
    browser.isSecureContext = true;
    return { browser, mode, device: { userAgent: 'Chrome', maxTouchPoints: 0, ...device } };
}

test('install prompt is retained, prevented, and called directly once', async () => {
    const { browser, device } = mockBrowser();
    const state = createPwaInstall();
    state.initialize(browser, device);
    const event = new Event('beforeinstallprompt', { cancelable: true });
    let called = 0;
    event.prompt = async () => { called++; };
    event.userChoice = Promise.resolve({ outcome: 'accepted' });
    browser.dispatchEvent(event);
    assert.equal(event.defaultPrevented, true);
    const request = state.install();
    assert.equal(called, 1);
    await state.install();
    await request;
    assert.equal(state.installed.value, true);
    assert.equal(called, 1);
});

test('dismissed prompt can fall back to manual installation', async () => {
    const { browser, device } = mockBrowser();
    const state = createPwaInstall();
    state.initialize(browser, device);
    const event = new Event('beforeinstallprompt', { cancelable: true });
    event.prompt = async () => {};
    event.userChoice = Promise.resolve({ outcome: 'dismissed' });
    browser.dispatchEvent(event);
    await state.install();
    assert.equal(state.installed.value, false);
    await state.install();
    assert.equal(state.guideOpen.value, true);
    browser.dispatchEvent(new Event('appinstalled'));
    assert.equal(state.guideOpen.value, false);
    assert.equal(state.installed.value, true);
});

test('standalone display or iOS installed state hides install option', () => {
    for (const mock of [mockBrowser(true), mockBrowser(false, { standalone: true })]) {
        const state = createPwaInstall();
        state.initialize(mock.browser, mock.device);
        assert.equal(state.installed.value, true);
    }
});

test('manual guidance handles iPad desktop UA, Android, Safari and insecure origins', () => {
    assert.match(installInstructions('Macintosh Safari', 5, true).join(' '), /Layar Utama/);
    assert.match(installInstructions('Android Chrome', 5, true).join(' '), /Instal aplikasi/);
    assert.match(installInstructions('Macintosh Safari', 0, true).join(' '), /Add to Dock/);
    assert.match(installInstructions('Chrome', 0, false).join(' '), /HTTPS/);
});
