import { expect } from '@playwright/test';
import type { Locator } from '@playwright/test';

/** A-PRJ-01 permits an initial project without lines. Only the review step persists it. */
export async function finishNewProject(dialog: Locator): Promise<void> {
    const advance = dialog.getByRole('button', { name: 'Lanjutkan', exact: true });
    await advance.click();
    await expect(dialog.getByRole('button', { name: 'Tambah baris', exact: true })).toBeVisible();
    const submit = dialog.getByRole('button', { name: 'Buat proyek', exact: true });
    await expect(submit).toHaveCount(0);
    await advance.click();
    await expect(submit).toBeEnabled();
    await submit.click();
}
