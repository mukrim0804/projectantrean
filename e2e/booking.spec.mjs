import { test, expect } from '@playwright/test';

test.describe('Karta & Co. Barbershop Booking E2E', () => {
  test('1. books an available slot end-to-end and locks it as booked (HTTP 201)', async ({ page }) => {
    await page.goto('/?lang=en');

    await expect(page.locator('#barberSelect option').first()).toBeAttached();
    await expect(page.locator('#serviceSelect option').first()).toBeAttached();
    await expect(page.locator('#slotSelect')).toHaveValue('14:00');
    await expect(page.locator('#btnSubmitBooking')).toBeEnabled();

    // Pick the second service to exercise service selection
    const secondServiceValue = await page.locator('#serviceSelect option').nth(1).getAttribute('value');
    if (secondServiceValue) {
      await page.locator('#serviceSelect').selectOption(secondServiceValue);
    }

    await page.locator('#customerNameInput').fill('Playwright Guest');
    await page.locator('#btnSubmitBooking').click();

    await expect(page.locator('#inspectorBody')).toContainText('201 CREATED');
    await expect(page.locator('#inspectorBody')).toContainText('bookings_barber_date_slot_unique');
    await expect(page.locator('#ledgerAlertTag')).toHaveText('201 CREATED');
    await expect(page.locator('#targetStatusBadge')).toContainText('Playwright Guest');
    await expect(page.locator('#btnSubmitBooking')).toBeDisabled();
    await expect(page.locator('#allChairsMatrix')).toContainText('Playwright Guest');
  });

  test('2. simulates double-booking race condition and surfaces HTTP 409 Conflict', async ({ page }) => {
    await page.goto('/?lang=en');

    await expect(page.locator('#slotSelect')).toHaveValue('14:00');
    await expect(page.locator('#btnSimulateDouble')).toBeEnabled();

    await page.locator('#customerNameInput').fill('Race Tester');
    await page.locator('#btnSimulateDouble').click();

    const inspector = page.locator('#inspectorBody');
    await expect(inspector).toContainText('201 CREATED');
    await expect(inspector).toContainText('409 CONFLICT');
    await expect(inspector).toContainText('bookings_barber_date_slot_unique');
    await expect(page.locator('#ledgerAlertTag')).toContainText('201 vs 409');
  });

  test('3. switches ID/EN locale and verifies /api/health, /docs/openapi.json, and /docs/api', async ({ page, request }) => {
    await page.goto('/?lang=en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.locator('label[for="customerNameInput"]')).toHaveText('Customer Name');

    // Toggle to Indonesian
    await page.locator('.lang-switcher a[hreflang="id"]').click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'id');
    await expect(page.locator('label[for="customerNameInput"]')).toHaveText('Nama Pelanggan');

    // Toggle back to English
    await page.locator('.lang-switcher a[hreflang="en"]').click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.locator('label[for="customerNameInput"]')).toHaveText('Customer Name');

    // Smoke-check /api/health
    const healthRes = await request.get('/api/health');
    expect(healthRes.status()).toBe(200);
    const healthJson = await healthRes.json();
    expect(healthJson.status).toBe('ok');
    expect(healthJson.checks.database.ok).toBe(true);
    expect(healthJson.checks.redis.ok).toBe(true);

    // Smoke-check /docs/openapi.json
    const specRes = await request.get('/docs/openapi.json');
    expect(specRes.status()).toBe(200);
    const specJson = await specRes.json();
    expect(specJson.openapi).toBe('3.1.0');
    expect(specJson.paths['/api/booking/store']).toBeTruthy();
    expect(specJson.paths['/api/health']).toBeTruthy();

    // Smoke-check /docs/api interactive UI
    const docsRes = await page.goto('/docs/api');
    expect(docsRes?.status()).toBe(200);
    await expect(page.locator('#api-reference')).toBeAttached();
  });
});
