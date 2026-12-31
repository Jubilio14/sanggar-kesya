import test from 'node:test';
import assert from 'node:assert/strict';
import { followRowDetail } from '../../resources/js/lib/rowNavigation.ts';

function fixture({ interactive = false, selection = false, hasLink = true, ...overrides } = {}) {
    let clicks = 0;
    const row = {
        ownerDocument: { getSelection: () => ({ isCollapsed: !selection, containsNode: () => selection }) },
        querySelector: selector => {
            assert.equal(selector, 'a[data-row-detail]');
            return hasLink ? { click: () => clicks++ } : null;
        },
    };
    const event = {
        defaultPrevented: false, button: 0,
        currentTarget: row,
        target: { closest: selector => {
            assert.match(selector, /a,button/);
            assert.match(selector, /data-row-no-navigation/);
            return interactive ? {} : null;
        } },
        ...overrides,
    };
    return { event, clicks: () => clicks };
}

test('clicking an ordinary cell follows its existing detail link once', () => {
    const { event, clicks } = fixture();
    followRowDetail(event);
    assert.equal(clicks(), 1);
});

test('row navigation does not hijack explicit links, controls, inner scroll regions or text selection', () => {
    for (const options of [{ interactive: true }, { selection: true }, { hasLink: false }, { defaultPrevented: true }, { button: 1 }, { ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }]) {
        const { event, clicks } = fixture(options);
        followRowDetail(event);
        assert.equal(clicks(), 0);
    }
});
