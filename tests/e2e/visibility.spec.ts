import { expect, test, type Page } from '@playwright/test';
import { amount, authFile, roles, type RoleName } from './support/users';

/*
 * What each role sees. The sidebar must match this list exactly: a missing link is a
 * broken page for that role, an extra one is a leak. Access by direct URL is covered by
 * tests/Feature/RoleMatrixTest.php.
 */
const sidebar: Record<RoleName, string[]> = {
    owner: [
        '/',
        '/dues',
        '/renewals',
        '/dashboard',
        '/forecast',
        '/reports/cash',
        '/clients',
        '/contracts',
        '/follow-ups',
        '/catalog',
        '/vault/access-log',
        '/services',
        '/deadlines',
        '/monitors',
        '/accounts',
        '/suppliers',
        '/categories',
        '/employees',
        '/attendance/sessions',
        '/payroll/close',
        '/users',
        '/offices',
        '/settings',
        '/audit-log',
    ],
    finance: [
        '/',
        '/dues',
        '/renewals',
        '/dashboard',
        '/forecast',
        '/reports/cash',
        '/clients',
        '/contracts',
        '/follow-ups',
        '/services',
        '/deadlines',
        '/monitors',
        '/accounts',
        '/suppliers',
        '/categories',
        '/attendance/sessions',
    ],
    manager: [
        '/',
        '/dues',
        '/renewals',
        '/dashboard',
        '/clients',
        '/contracts',
        '/follow-ups',
        '/services',
        '/deadlines',
        '/monitors',
    ],
    technical: [
        '/',
        '/clients',
        '/follow-ups',
        '/services',
        '/deadlines',
        '/monitors',
    ],
};

async function sidebarLinks(page: Page): Promise<string[]> {
    const hrefs = await page
        .locator('[data-sidebar="sidebar"] a[href]')
        .evaluateAll((links) =>
            links.map((a) => new URL((a as HTMLAnchorElement).href).pathname),
        );

    return [...new Set(hrefs)];
}

/** Opens a page and fails on a server error, a 403, or a JavaScript error. */
async function openCleanly(page: Page, path: string): Promise<void> {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));

    const response = await page.goto(path);

    expect(response?.status(), `${path} answered ${response?.status()}`).toBe(
        200,
    );
    await expect(page.locator('h1').first()).toBeVisible();
    expect(errors, `${path} threw: ${errors.join(' | ')}`).toEqual([]);
}

for (const role of roles) {
    test.describe(`${role}`, () => {
        test.use({ storageState: authFile(role) });

        test('sees exactly its sidebar links', async ({ page }) => {
            await page.goto('/');

            expect((await sidebarLinks(page)).sort()).toEqual(
                [...sidebar[role]].sort(),
            );
        });

        test('can open every page in its sidebar', async ({ page }) => {
            for (const path of sidebar[role]) {
                await openCleanly(page, path);
            }
        });
    });
}

test.describe('technical', () => {
    test.use({ storageState: authFile('technical') });

    test('never sees an amount', async ({ page }) => {
        const pages = [...sidebar.technical];

        // Add the first client and the first service (when there is one), with every client tab.
        const firstRecord = async (list: string) => {
            await page.goto(list);
            await page.waitForLoadState('networkidle');
            const hrefs = await page
                .locator('main a[href]')
                .evaluateAll((links) =>
                    links.map(
                        (a) => new URL((a as HTMLAnchorElement).href).pathname,
                    ),
                );

            return (
                hrefs.find((href) => new RegExp(`^${list}/\\d+$`).test(href)) ??
                null
            );
        };
        const client = await firstRecord('/clients');
        const service = await firstRecord('/services');

        if (client) {
            pages.push(client);

            for (const tab of [
                'timeline',
                'services',
                'contacts',
                'files',
                'credentials',
            ]) {
                pages.push(`${client}?tab=${tab}`);
            }
        }

        if (service) {
            pages.push(service);
        }

        for (const path of pages) {
            await page.goto(path);
            await page.waitForLoadState('networkidle');

            expect(
                await page.locator('main').innerText(),
                `amount shown on ${path}`,
            ).not.toMatch(amount);
        }
    });

    test('is sent back from the money pages', async ({ page }) => {
        for (const path of [
            '/contracts',
            '/renewals',
            '/dashboard',
            '/accounts',
        ]) {
            const response = await page.goto(path);

            expect(response?.status(), path).toBe(403);
        }
    });
});
