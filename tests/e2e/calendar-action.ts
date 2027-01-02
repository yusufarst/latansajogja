import { expect } from '@playwright/test';
import type { Locator } from '@playwright/test';

/** Drive the same calendar as a user. Verify the form control submitted to Laravel. */
export async function chooseDay(field: Locator, iso: string) {
    expect(iso).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    const picker = field.locator('..').locator('button.cb');
    await picker.click();
    const panel = field
        .page()
        .getByRole('dialog')
        .filter({ has: field.page().getByRole('grid') })
        .last();
    await expect(panel).toBeVisible();
    const year = panel.getByRole('combobox', { name: 'Tahun', exact: true });
    const month = panel.getByRole('combobox', { name: 'Bulan', exact: true });
    if ((await year.inputValue()) !== iso.slice(0, 4)) await year.selectOption(iso.slice(0, 4));
    const number = String(Number(iso.slice(5, 7)));
    if ((await month.inputValue()) !== number) await month.selectOption(number);
    await panel.locator(`button[data-v="${iso}"]`).click();
    await expect(picker).toHaveAttribute('aria-expanded', 'false');
    await expect(field).toHaveValue(iso);
}
