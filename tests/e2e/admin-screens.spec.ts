import { expect, test } from '@playwright/test';

test('the owner can open the main admin and client screens', async ({
    page,
}) => {
    for (const [path, heading] of [
        ['/clients', 'Clients'],
        ['/contracts', 'Contracts'],
        ['/offices', 'Offices'],
        ['/users', 'Users'],
        ['/settings', 'Settings'],
        ['/audit-log', 'Audit log'],
    ] as const) {
        await page.goto(path);
        await expect(
            page.getByRole('heading', { level: 1, name: heading }),
        ).toBeVisible();
    }
});
