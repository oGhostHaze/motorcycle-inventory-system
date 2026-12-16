// Progressive enhancement: without JS, every table remains scrollable and usable.
const keyboardHeaders = new WeakSet();
function enhanceResponsiveViews() {
    document.querySelectorAll('.responsive-app table').forEach((table) => {
        const headers = Array.from(table.tHead?.rows[0]?.cells ?? []);
        if (!headers.length) return;
        const canShowCards = table.hasAttribute('data-mobile-cards') && table.tHead.rows.length === 1
            && headers.every((header) => header.colSpan === 1);
        if (canShowCards) table.classList.add('responsive-records');

        const container = table.parentElement;
        if (container?.classList.contains('overflow-x-auto')) {
            container.classList.add('responsive-table-container');
            const cards = canShowCards && window.innerWidth < 768;
            const scrollable = !cards && container.scrollWidth > container.clientWidth + 1;
            container.dataset.scrollable = String(scrollable);
            if (scrollable && window.innerWidth < 1024) {
                container.setAttribute('tabindex', '0');
                container.setAttribute('role', 'region');
                container.setAttribute('aria-label', 'Data table. Scroll horizontally to see all columns.');
            } else {
                container.removeAttribute('tabindex');
                container.removeAttribute('role');
                container.removeAttribute('aria-label');
            }
        }

        // Complex grouped headers keep their table presentation.
        if (!canShowCards) return;
        table.setAttribute('role', 'table');
        table.tHead.setAttribute('role', 'rowgroup');
        table.tHead.rows[0].setAttribute('role', 'row');
        const labels = headers.map((header, index) => {
            header.setAttribute('role', 'columnheader');
            header.setAttribute('scope', 'col');
            const sortable = ['wire:click', '@click', 'x-on:click'].some((attribute) => header.hasAttribute(attribute));
            const control = header.querySelector('button, input, select, a') || sortable;
            header.classList.toggle('responsive-column-control', Boolean(control));
            if (sortable && !keyboardHeaders.has(header)) {
                header.tabIndex = 0;
                header.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        header.click();
                    }
                });
                keyboardHeaders.add(header);
            }
            return header.textContent.trim().replace(/\s+/g, ' ') || (index === headers.length - 1 ? 'Actions' : 'Select');
        });
        Array.from(table.tBodies).forEach((body) => {
            body.setAttribute('role', 'rowgroup');
            Array.from(body.rows).forEach((row) => {
                row.setAttribute('role', 'row');
                Array.from(row.cells).forEach((cell, index) => {
                    cell.setAttribute('role', 'cell');
                    // Empty states and expandable detail rows span all columns.
                    if (cell.colSpan === 1 && row.cells.length === labels.length) {
                        cell.dataset.label = labels[index];
                    } else {
                        delete cell.dataset.label;
                    }
                });
            });
        });
    });

    // MaryUI buttons often expose a tooltip but no accessible name.
    document.querySelectorAll('.responsive-app button:not([aria-label]), .responsive-app [role="button"]:not([aria-label])').forEach((button) => {
        if (button.textContent.trim()) return;
        const description = button.getAttribute('title') || button.closest('[data-tip]')?.getAttribute('data-tip')
            || (button.closest('.modal-box form[method="dialog"]') ? 'Close dialog' : null);
        if (description) button.setAttribute('aria-label', description);
    });
    document.querySelectorAll('.responsive-app input.theme-controller').forEach((input) => {
        input.setAttribute('aria-label', 'Toggle color theme');
    });
}

let queued = false;
function scheduleEnhancement() {
    if (queued) return;
    queued = true;
    requestAnimationFrame(() => {
        queued = false;
        enhanceResponsiveViews();
    });
}

document.addEventListener('DOMContentLoaded', scheduleEnhancement);
document.addEventListener('livewire:navigated', scheduleEnhancement);
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('morphed', scheduleEnhancement);
});
window.addEventListener('resize', scheduleEnhancement, { passive: true });

// iOS/Android keyboards resize the visual viewport rather than the layout viewport.
function updateVisualViewport() {
    document.documentElement.style.setProperty('--visual-viewport-height', `${window.visualViewport?.height ?? window.innerHeight}px`);
    document.documentElement.style.setProperty('--visual-viewport-top', `${window.visualViewport?.offsetTop ?? 0}px`);
}
window.visualViewport?.addEventListener('resize', updateVisualViewport, { passive: true });
window.visualViewport?.addEventListener('scroll', updateVisualViewport, { passive: true });
updateVisualViewport();
