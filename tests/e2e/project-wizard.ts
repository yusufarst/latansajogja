import { expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

/**
 * The creation screen is a real history entry. Editing and duplicating still use dialogs.
 * Pin the route, mode and visibility so a different overlay cannot satisfy these tests.
 */
export async function expectProjectWizard(page: Page): Promise<Locator> {
    await expect(page).toHaveURL(/\/projects\?create=1$/);
    const form = page.locator('main [data-test="project-dialog"][data-mode="create"]');
    await expect(form).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Buat proyek', level: 1 })).toBeVisible();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    return form;
}

export async function openProjectWizard(page: Page): Promise<Locator> {
    const trigger = page.locator('[data-test="add-project"]:visible');
    await expect(trigger).toHaveAccessibleName('Buat proyek');
    await expect(trigger).toBeInViewport();
    await trigger.click();
    return expectProjectWizard(page);
}

/** A-PRJ-01 permits an initial project without lines. Only the review step persists it. */
export async function finishNewProject(form: Locator): Promise<void> {
    const advance = form.getByRole('button', { name: 'Lanjutkan', exact: true });
    await advance.click();
    await expect(form.getByRole('button', { name: 'Tambah baris', exact: true })).toBeVisible();
    const submit = form.getByRole('button', { name: 'Buat proyek', exact: true });
    await expect(submit).toHaveCount(0);
    await advance.click();
    await expect(submit).toBeEnabled();
    await submit.click();
}
