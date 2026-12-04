import { test as setup } from '@playwright/test';
import { authFile, logIn, roles } from './support/users';

// Log in once per role and keep the session, so every spec starts signed in.
for (const role of roles) {
    setup(`log in as ${role}`, async ({ page }) => {
        await logIn(page, role);
        await page.context().storageState({ path: authFile(role) });
    });
}
