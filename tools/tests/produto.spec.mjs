// Fichas: cor e tamanho (atributos do cliente), artigo só por orçamento, dados estruturados.
// Usa os produtos de teste (wp cdf fixtures), criados e apagados pelos próprios testes.
import { test, expect } from '@playwright/test';
import { jsonLd } from '../helpers.mjs';

test('escolhe-se só a cor (lista); os tamanhos só aparecem nas especificações', async ({ page }) => {
  await page.goto('/produto/t-shirt-de-teste/');
  await expect(page.locator('.cdf-price--single')).toContainText('+ IVA');
  await expect(page.locator('.cdf-price--single')).toContainText('c/ IVA');
  const btn = page.locator('.single_add_to_cart_button');
  await expect(btn).toHaveClass(/disabled/);
  // Todos os atributos em lista suspensa; o tamanho não se escolhe na ficha.
  await expect(page.locator('.variations select')).toHaveCount(1);
  await expect(page.locator('.variations')).not.toContainText('Tamanho');
  await expect(page.locator('.cdf-swatch-btn')).toHaveCount(0);
  // Cada cor aparece uma só vez, mesmo havendo uma variação por cor e tamanho.
  await expect(page.locator('.variations select option', { hasText: 'Preto' })).toHaveCount(1);
  await expect(page.locator('.cdf-specs')).toContainText('Tamanho');
  await expect(page.locator('.cdf-specs')).toContainText('S, M, L, XL');
  const img = page.locator('.cdf-gallery__img');
  const before = await img.getAttribute('src');
  await page.locator('.variations select').selectOption({ label: 'Preto' });
  await expect(page.locator('[data-cdf-sku]')).toHaveText(/^TESTE-TS\.1-/);
  await expect(img).not.toHaveAttribute('src', before);
  await expect(btn).not.toHaveClass(/disabled/);
});

test('no carrinho fica a cor escolhida, sem tamanho', async ({ page }) => {
  await page.goto('/produto/t-shirt-de-teste/?attribute_pa_cor=azul-marinho');
  const btn = page.locator('.single_add_to_cart_button');
  // O WooCommerce só ativa o botão depois de resolver a variação no browser.
  await expect(btn).not.toHaveClass(/disabled/);
  await expect(page.locator('input.variation_id')).not.toHaveValue(/^0?$/);
  await btn.click();
  await expect(page.locator('.woocommerce-message')).toBeVisible();
  await expect(page.locator('.cdf-action--cart .cdf-badge')).toHaveText('1');
  await page.goto('/carrinho/');
  const row = page.locator('tr.cart_item', { hasText: 'T-shirt de teste' });
  await expect(row).toContainText('Azul marinho');
  await expect(row).not.toContainText(/\b(S|M|L|XL)\b/);
  await expect(row).toContainText('10,00');
});

test('artigo sem preço: nunca vendido por zero, segue para orçamento', async ({ page }) => {
  await page.goto('/produto/tampoes-auditivos-de-teste/');
  await expect(page.locator('.cdf-price--quote')).toHaveText('Preço sob orçamento');
  await expect(page.locator('.single_add_to_cart_button')).toHaveCount(0);
  await page.locator('.cdf-quote-add-form input[name="quantity"]').fill('25');
  await page.locator('.cdf-quote-add-form .cdf-quote-add').click();
  await expect(page.locator('.woocommerce-message')).toContainText('pedido de orçamento');
  await expect(page.locator('.cdf-action--quote .cdf-badge')).toHaveText('1');
  // Sem preço não há oferta: o WooCommerce não publica Product (exige offers/review) — nada é inventado.
  const ld = await jsonLd(page);
  expect(ld.some((d) => d['@type'] === 'Product' && d.offers)).toBeFalsy();
  expect(ld.some((d) => d['@type'] === 'BreadcrumbList')).toBeTruthy();
});

test('dados estruturados de produto com preço sem IVA e moeda', async ({ page }) => {
  await page.goto('/produto/t-shirt-de-teste/');
  const ld = await jsonLd(page);
  const product = ld.find((d) => d['@type'] === 'Product');
  expect(product.brand.name).toBe('Valento');
  const offers = [].concat(product.offers);
  expect(offers[0].priceCurrency || offers[0].priceSpecification?.[0]?.priceCurrency).toBe('EUR');
  expect(product.aggregateRating).toBeUndefined();
  expect(ld.some((d) => d['@type'] === 'BreadcrumbList')).toBeTruthy();
});
