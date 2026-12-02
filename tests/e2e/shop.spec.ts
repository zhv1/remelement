import { expect, test } from '@playwright/test';

test('guest searches for a product and completes checkout', async ({ page }) => {
  await page.goto('/catalog?search=E2E+%D0%A2%D0%B5%D1%81%D1%82%D0%BE%D0%B2%D0%B0%D1%8F');

  const productLink = page.getByRole('link', { name: 'E2E Тестовая арка', exact: true });
  await expect(productLink).toBeVisible();
  await productLink.click();

  await expect(page).toHaveURL(/\/catalog\/\d+$/);
  await page.getByRole('button', { name: 'В корзину', exact: true }).click();
  await page.getByRole('button', { name: 'Открыть корзину' }).click();
  await page.getByRole('link', { name: 'Оформить заказ', exact: true }).click();

  await expect(page).toHaveURL('/checkout');
  await page.locator('form input[type="text"]').first().fill('Иван');
  await page.locator('input[type="tel"]').fill('+7 (999) 000-00-00');
  await page.getByRole('button', { name: 'Оформить заказ', exact: true }).click();

  await expect(page).toHaveURL(/\/checkout\/success\?order_id=\d+$/);
  await expect(page.getByRole('heading', { name: /Заказ ORD-\d+ оформлен!/ })).toBeVisible();
  await expect(page.getByText('E2E Тестовая арка × 1')).toBeVisible();
});

test('catalog and autocomplete find wipers by a colloquial singular query', async ({ page }) => {
  await page.goto('/');

  const search = page.getByRole('searchbox', { name: 'Поиск по каталогу' }).first();
  await search.fill('дворник');
  await expect(page.getByRole('button', { name: /E2E Щётка стеклоочистителя/ })).toBeVisible();
  await search.press('Enter');

  await expect(page).toHaveURL(/\/catalog\?search=/);
  await expect(page.getByRole('link', { name: 'E2E Щётка стеклоочистителя', exact: true })).toBeVisible();
});

test('mobile catalog keeps prices readable without horizontal overflow', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/catalog?search=E2E+%D0%A2%D0%B5%D1%81%D1%82%D0%BE%D0%B2%D0%B0%D1%8F');

  await expect(page.getByRole('link', { name: 'E2E Тестовая арка', exact: true })).toBeVisible();
  const price = page.getByText('2 500 ₽', { exact: true }).first();
  await expect(price).toBeVisible();
  await expect(price).toHaveCSS('white-space', 'nowrap');

  const hasHorizontalOverflow = await page.evaluate(
    () => document.documentElement.scrollWidth > window.innerWidth,
  );
  expect(hasHorizontalOverflow).toBe(false);
});

test('public pages expose SEO metadata and a sitemap', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', /порогов и арок/);
  await expect(page.locator('meta[property="og:title"]')).toHaveAttribute('content', /Ремэлемент/);
  await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', 'http://127.0.0.1:8001/');

  await page.goto('/sitemap.xml');
  await expect(page.locator('loc').first()).toHaveText('http://127.0.0.1:8001');
  await expect(page.locator('loc')).toHaveCount(7);
});
