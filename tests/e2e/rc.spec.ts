import { expect, test } from '@playwright/test';

const base = process.env.RC_BASE_URL ?? 'http://127.0.0.1:9876';
const password = process.env.RC_E2E_PASSWORD ?? 'password';

async function signIn(page: import('@playwright/test').Page, path: string, email: string) {
  await page.goto(`${base}${path}`);
  await page.locator('#email').fill(email);
  await page.locator('#password').fill(password);
  await page.getByRole('button', { name: /sign in/i }).click();
}

test.describe('V2 RC isolated browser', () => {
  test('health and public displays load', async ({ page }) => {
    const health = await page.goto(`${base}/up`);
    expect(health?.ok()).toBeTruthy();
    await page.goto(`${base}/display/menu`);
    await expect(page.getByRole('heading', { name: /menu/i })).toBeVisible();
    await page.goto(`${base}/display/tokens`);
    await expect(page.locator('h1')).toBeVisible();
    await page.goto(`${base}/kiosk`);
    await expect(page.locator('body')).toBeVisible();
    await page.goto(`${base}/cashier/login`);
    await expect(page.locator('#email')).toBeVisible();
    await page.goto(`${base}/administrator/login`);
    await expect(page.locator('#email')).toBeVisible();
    await page.goto(`${base}/chef/login`);
    await expect(page.locator('#email')).toBeVisible();
    await page.goto(`${base}/waiter/login`);
    await expect(page.locator('#email')).toBeVisible();
    await page.goto(`${base}/platform/login`);
    await expect(page.locator('#email')).toBeVisible();
  });

  test('cashier opens till and creates a cash ticket', async ({ page }) => {
    await signIn(page, '/cashier/login', 'rc.cashier@example.test');
    await expect(page).toHaveURL(/cashier\/dashboard/);
    const openingCash = page.locator('input[name="opening_cash"]');
    if (await openingCash.isVisible()) {
      await openingCash.fill('50');
      await page.getByRole('button', { name: /open till/i }).click();
    }
    await page.getByRole('link', { name: 'New ticket', exact: true }).click();
    await expect(page.getByRole('button', { name: /create ticket/i })).toBeVisible();
    await page.getByRole('button', { name: /create ticket/i }).click();
    await expect(page).toHaveURL(/cashier\/tickets\/\d+/);
    await page.getByRole('button', { name: 'Record tender' }).click();
    await expect(page.locator('body')).toContainText(/confirmed|cash/i);
  });

  test('owner can open named reports', async ({ page }) => {
    await signIn(page, '/administrator/login', 'rc.owner@example.test');
    await page.goto(`${base}/administrator/reports/named`);
    await expect(page.getByRole('heading', { name: /named reports/i })).toBeVisible();
  });
});
