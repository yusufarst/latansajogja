import { test as setup } from '@playwright/test';
import { signIn } from './support';

setup('sign in as the synthetic owner', async ({ page }) => {
    await signIn(page);
    await page.context().storageState({ path: 'reports/.auth/owner.json' });
});
