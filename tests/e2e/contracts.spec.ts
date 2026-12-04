import { expect, test, type Page } from '@playwright/test';

async function newClient(page: Page, name: string): Promise<string> {
    await page.goto('/clients');
    await page.getByRole('button', { name: 'New client' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Name', { exact: true }).fill(name);
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(page).toHaveURL(/\/clients\/\d+$/);

    return new URL(page.url()).pathname;
}

async function newMonthlyContract(
    page: Page,
    clientName: string,
    amount: string,
): Promise<void> {
    await page.goto('/contracts');
    await page.getByRole('button', { name: 'New contract' }).click();
    const dialog = page.getByRole('dialog');

    // The client picker is named by its "Client" label.
    await dialog.getByRole('combobox', { name: 'Client' }).click();
    await page.keyboard.type(clientName);
    await page.getByRole('option', { name: new RegExp(clientName) }).click();

    await dialog.getByLabel('Description of line 1').fill('E2E hosting');
    await dialog
        .getByLabel('Unit price of line 1')
        .getByRole('textbox')
        .fill(amount);
    await dialog.getByRole('combobox', { name: 'Cycle' }).click();
    await page.getByRole('option', { name: 'Monthly' }).click();
    await dialog.getByRole('button', { name: 'Save' }).click();

    await expect(page).toHaveURL(/\/contracts\/\d+$/);
}

test('a contract needs a client, an amount and a cycle', async ({ page }) => {
    await page.goto('/contracts');
    await page.getByRole('button', { name: 'New contract' }).click();
    const dialog = page.getByRole('dialog');

    await dialog.getByRole('button', { name: 'Save' }).click();

    await expect(
        dialog.getByText('The client field is required.'),
    ).toBeVisible();
    await expect(
        dialog.getByText("Enter the amount, or add the contract's lines."),
    ).toBeVisible();
    await expect(
        dialog.getByText('The cycle field is required.'),
    ).toBeVisible();
});

test('contract, partial payment, then reversal', async ({ page }) => {
    const clientName = `E2E Pay ${Date.now()}`;
    const clientPath = await newClient(page, clientName);
    await newMonthlyContract(page, clientName, '12000');

    await expect(
        page.getByRole('heading', { name: `SaaS renewal · ${clientName}` }),
    ).toBeVisible();
    const main = page.locator('main');
    await expect(main.getByText('Pending')).toBeVisible();

    // A new due with money on it can no longer be cancelled.
    await main.getByRole('button', { name: 'Pay', exact: true }).click();
    const pay = page.getByRole('dialog');
    await expect(pay.getByText(/Remaining 12,000\.00 DA/)).toBeVisible();
    await pay.getByRole('combobox', { name: 'Account' }).click();
    await page.getByRole('option').first().click();
    // fill() replaces the prefilled remaining amount, as a paste or Tab-then-type would
    // (the money field used to append to it instead: QA bug B1).
    await pay.locator('#pay-amount').fill('5000');
    await pay.getByRole('button', { name: 'Record payment' }).click();

    await expect(page.getByText('Payment recorded.')).toBeVisible();
    await expect(main.getByText('7,000.00 DA remaining')).toBeVisible();

    await page.goto(`${clientPath}?tab=billing`);
    await expect(main.getByText('Owes now')).toBeVisible();
    await main.getByRole('button', { name: 'Reverse' }).click();
    const reverse = page.getByRole('dialog');
    await reverse.getByRole('button', { name: 'Reverse payment' }).click();
    await expect(
        reverse.getByText('Enter a reason for reversing this payment.'),
    ).toBeVisible();
    await reverse.getByRole('textbox').fill('E2E reversal');
    await reverse.getByRole('button', { name: 'Reverse payment' }).click();

    await expect(page.getByText('Payment reversed.')).toBeVisible();
    await expect(main.getByText('Reversed: E2E reversal')).toBeVisible();
});
