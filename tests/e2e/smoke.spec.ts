import { expect, test } from '@playwright/test';
import { emailOf, logIn } from './support/users';

// Starts signed out, so it also proves the login screen works.
test.use({ storageState: { cookies: [], origins: [] } });

test('login then reach Today', async ({ page }) => {
    await logIn(page, 'owner');

    await expect(page.getByRole('heading', { level: 1 })).toContainText(
        /Good (morning|afternoon|evening)/,
    );
});

test('a wrong password is refused with a message', async ({ page }) => {
    await page.goto('/login');
    await page.getByRole('tab', { name: 'Email & password' }).click();
    await page.getByLabel('Email address').fill(emailOf('owner'));
    await page.getByLabel('Password', { exact: true }).fill('not-the-password');
    await page.getByRole('button', { name: 'Log in' }).click();

    await expect(
        page.getByText('These credentials do not match our records.'),
    ).toBeVisible();
    await expect(page).toHaveURL(/\/login$/);
});

test('a wrong 4-digit code is refused', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('4-digit code').pressSequentially('9999');

    await expect(page.getByText('That code is not right.')).toBeVisible();
});

test('guests are sent to the login screen', async ({ page }) => {
    await page.goto('/clients');

    await expect(page).toHaveURL(/\/login$/);
});
