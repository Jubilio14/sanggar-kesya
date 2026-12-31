// Keep a real detail link in the row for keyboard users, browser link menus,
// and modified clicks. A plain click elsewhere follows that same link.
const interactive = 'a,button,input,select,textarea,label,summary,[contenteditable],[role="button"],[role="link"],[data-row-no-navigation]';

export function followRowDetail(event: MouseEvent): void {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const target = event.target as Element | null;
    const row = event.currentTarget as HTMLElement | null;
    if (!row || !target?.closest || target.closest(interactive)) return;
    const selection = row.ownerDocument.getSelection();
    if (selection && !selection.isCollapsed && selection.containsNode(row, true)) return;
    row.querySelector<HTMLAnchorElement>('a[data-row-detail]')?.click();
}
