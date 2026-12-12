import { chromium } from '@playwright/test';
const baseUrl = process.env.CRM_BASE_URL || 'http://127.0.0.1:8000';
const browser = await chromium.launch({channel: 'chrome', headless: true});
const page = await browser.newPage({viewport: {width: 1440, height: 1000}});
const errors = [];
page.on('pageerror', error => errors.push(error.message));
await page.goto(baseUrl + '/login');
await page.locator('input[name=email]').fill(process.env.CRM_TEST_EMAIL);
await page.locator('input[name=password]').fill(process.env.CRM_TEST_PASSWORD);
await page.locator('button[type=submit]').click();
await page.waitForURL('**/leads');
for (const path of ['dashboard','company','projects','employees','teams','followups','visits','inventory','bookings','integrations','audit','profile','reports','customers','whatsapp','analytics','marketing','calendar','visitors','bulk-assignment']) {
    const response = await page.goto(baseUrl + '/' + path);
    if (response.status() !== 200) throw new Error(path + ': HTTP ' + response.status());
}
await page.goto(baseUrl + '/whatsapp');
await page.screenshot({path: 'storage/app/ui-checks/whatsapp-inbox-desktop.png', fullPage: true});
await page.goto(baseUrl + '/dashboard');
await page.screenshot({path: 'storage/app/ui-checks/dashboard-desktop.png', fullPage: true});
const initial = await page.locator('.app-sidebar').boundingBox();
await page.evaluate(() => window.scrollTo(0, 600));
const after = await page.locator('.app-sidebar').boundingBox();

if (initial.y !== 0 || after.y !== 0) throw new Error('Sidebar is not fixed.');
await page.setViewportSize({width: 390, height: 844});
await page.reload();
await page.locator('[data-lte-toggle=sidebar]').click();
await page.waitForTimeout(400);
const mobile = await page.locator('.app-sidebar').boundingBox();
if (await page.locator('.app-sidebar').evaluate(e => getComputedStyle(e).visibility) !== 'visible') throw new Error('Mobile sidebar is hidden');
if (mobile.x < -1) throw new Error('Mobile sidebar did not open.');
await page.screenshot({path: 'storage/app/ui-checks/dashboard-mobile-menu.png', fullPage: false});
if (errors.length) throw new Error(errors.join('\n'));
console.log('Verified 20 authenticated pages, fixed sidebar, mobile menu; no JavaScript errors.');
await browser.close();
