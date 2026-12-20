import { expect, test, type Page } from '@playwright/test';

const base = process.env.UAT_BASE_URL ?? process.env.RC_BASE_URL ?? 'http://127.0.0.1:9877';
const password = process.env.UAT_PASSWORD ?? 'Demo-UAT-2026!';

async function signIn(page: Page, path: string, email: string) {
  await page.goto(`${base}${path}`);
  await page.locator('#email').fill(email);
  await page.locator('#password').fill(password);
  await page.getByRole('button', { name: /sign in/i }).click();
}

test.describe('V2 UAT isolated browser', () => {
  test('public customer kiosk menu and login surfaces', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (err) => errors.push(err.message));
    expect((await page.goto(`${base}/up`))?.ok()).toBeTruthy();
    expect((await page.goto(`${base}/`))?.ok()).toBeTruthy();
    await page.goto(`${base}/login`);
    await expect(page.locator('body')).toBeVisible();
    await page.goto(`${base}/kiosk`);
    await expect(page.getByRole('heading', { name: /self-order kiosk/i })).toBeVisible();
    await expect(page.getByText('Americano')).toBeVisible();
    await page.goto(`${base}/display/menu`);
    await expect(page.locator('body')).toContainText(/menu|published items/i);
    expect(errors).toEqual([]);
  });

  test('cashier POS cash ticket', async ({ page }) => {
    await signIn(page, '/cashier/login', 'harbour.cashier@demo.test');
    await expect(page).toHaveURL(/cashier\/dashboard/);
    const opening = page.locator('input[name="opening_cash"]');
    if (await opening.isVisible()) {
      await opening.fill('50');
      await page.getByRole('button', { name: /open till/i }).click();
    }
    await page.getByRole('link', { name: 'New ticket', exact: true }).click();
    await page.getByRole('button', { name: /create ticket/i }).click();
    await expect(page).toHaveURL(/cashier\/tickets\/\d+/);
    await page.getByRole('button', { name: 'Record tender' }).click();
    await expect(page.locator('body')).toContainText(/confirmed|cash/i);
  });

  test('captain waiter dashboard and floor', async ({ page }) => {
    await signIn(page, '/waiter/login', 'harbour.waiter@demo.test');
    await expect(page.locator('body')).toContainText(/Waiter|Available|Tables/i);
    await page.goto(`${base}/floor`);
    await expect(page.locator('body')).toBeVisible();
  });

  test('kitchen KDS as chef and bar denied', async ({ page }) => {
    await signIn(page, '/chef/login', 'harbour.chef@demo.test');
    await page.goto(`${base}/kds/kitchen`);
    await expect(page.getByRole('heading', { name: /kitchen/i })).toBeVisible();
    const denied = await page.goto(`${base}/kds/bar`);
    expect(denied?.status() ?? 0).toBeGreaterThanOrEqual(400);
  });

  test('bar KDS as barista', async ({ page }) => {
    await signIn(page, '/barista/login', 'harbour.barista@demo.test');
    await page.goto(`${base}/kds/bar`);
    await expect(page.getByRole('heading', { name: /bar/i })).toBeVisible();
  });

  test('operator reconciliation', async ({ page }) => {
    await signIn(page, '/operator/login', 'harbour.operator@demo.test');
    await page.goto(`${base}/operator/reconciliation`);
    await expect(page.locator('body')).toContainText(/Paid Transactions Today|Cash Received/i);
  });

  test('owner support CRM payroll HO procurement reports AI', async ({ page }) => {
    await signIn(page, '/administrator/login', 'harbour.owner@demo.test');
    await page.goto(`${base}/administrator/support`);
    await expect(page.locator('body')).toContainText(/support|ticket/i);
    await page.goto(`${base}/administrator/campaigns`);
    await expect(page.locator('body')).toContainText(/campaign/i);
    await page.goto(`${base}/administrator/workforce`);
    await expect(page.locator('body')).toContainText(/Workforce|Headcount/i);
    await page.goto(`${base}/administrator/head-office`);
    await expect(page.locator('body')).toBeVisible();
    await page.goto(`${base}/administrator/procurement`);
    await expect(page.locator('body')).toContainText(/Procurement|On-hand/i);
    await page.goto(`${base}/administrator/reports/named`);
    await expect(page.getByRole('heading', { name: /named reports/i })).toBeVisible();
    await page.goto(`${base}/administrator/intelligence`);
    await expect(page.locator('body')).toContainText(/Intelligence|Read-only assistant/i);
    await page.locator('input[name="question"]').fill('What were sales?');
    await page.getByRole('button', { name: 'Ask' }).click();
    await expect(page.locator('body')).toBeVisible();
  });

  test('waiter cannot open procurement', async ({ page }) => {
    await signIn(page, '/waiter/login', 'harbour.waiter@demo.test');
    const response = await page.goto(`${base}/administrator/procurement`);
    expect(response?.status() ?? 0).toBeGreaterThanOrEqual(400);
  });

  test('garden owner isolated from harbour emails', async ({ page }) => {
    await signIn(page, '/administrator/login', 'garden.owner@demo.test');
    await page.goto(`${base}/administrator/reports/named`);
    await expect(page.getByRole('heading', { name: /named reports/i })).toBeVisible();
    await expect(page.locator('body')).not.toContainText('harbour.owner@demo.test');
  });

  test('platform agent support', async ({ page }) => {
    await signIn(page, '/platform/login', 'platform.agent@demo.test');
    await page.goto(`${base}/platform/support`);
    await expect(page.locator('body')).toContainText(/support|ticket/i);
  });

  test('mobile viewport kiosk and cashier login', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`${base}/kiosk`);
    await expect(page.getByRole('heading', { name: /self-order kiosk/i })).toBeVisible();
    await page.goto(`${base}/cashier/login`);
    await expect(page.locator('#email')).toBeVisible();
  });
});
