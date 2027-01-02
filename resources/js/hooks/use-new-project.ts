import { router } from '@inertiajs/react';

let origin: { url: string; trigger: string } | null = null;

/** A-PRJ-01 opens the same full workspace from every entry point. Keep no form data or record outside it. */
export function openNewProject() {
    const path = window.location.pathname + window.location.search;
    const focused = document.activeElement;
    origin = {
        url: path,
        trigger:
            focused instanceof HTMLElement && focused.dataset.test === 'add-project'
                ? '[data-test="add-project"]'
                : '[data-test="nav-search"],[data-test="phone-search"],[data-test="open-menu"]',
    };
    router.visit('/projects?create=1');
}
export function closeNewProject() {
    const previous = origin;
    router.visit(previous?.url ?? '/projects', {
        replace: true,
        onSuccess: () => {
            origin = null;
            requestAnimationFrame(() =>
                document.querySelector<HTMLElement>(previous?.trigger ?? '[data-test="add-project"]')?.focus(),
            );
        },
    });
}
