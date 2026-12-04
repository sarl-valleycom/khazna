import { expect, type Page } from '@playwright/test';

/**
 * One account per role. The defaults are the DemoSeeder accounts
 * (`php artisan db:seed --class=DemoSeeder`, password "password" locally).
 * Point the suite at other accounts with E2E_<ROLE>_EMAIL and E2E_PASSWORD.
 */
export const roles = ['owner', 'finance', 'manager', 'technical'] as const;
export type RoleName = (typeof roles)[number];

const defaults: Record<RoleName, string> = {
    owner: 'owner@khazna.test',
    finance: 'finance@khazna.test',
    manager: 'algiers@khazna.test',
    technical: 'tech@khazna.test',
};

export function emailOf(role: RoleName): string {
    return process.env[`E2E_${role.toUpperCase()}_EMAIL`] ?? defaults[role];
}

export const password = process.env.E2E_PASSWORD ?? 'password';

export const authFile = (role: RoleName) => `tests/e2e/.auth/${role}.json`;

export async function logIn(page: Page, role: RoleName): Promise<void> {
    await page.goto('/login');
    await page.getByRole('tab', { name: 'Email & password' }).click();
    await page.getByLabel('Email address').fill(emailOf(role));
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page).toHaveURL(/\/$/);
}

/** Any amount as the app prints it: "12,000.00 DA". */
export const amount = /\d[\d,]*\.\d{2}\s?DA/;
