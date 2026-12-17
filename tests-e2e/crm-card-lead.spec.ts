import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: e-mail no card do CRM.
 * - "Novo Card" só com nome e e-mail; e-mail inválido e lead repetido avisam.
 * - Card antigo, sem lead, ganha o e-mail pelo próprio card.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');

type Fixture = { u: string; boardId: number; cardId: number; admin: { id: number; email: string; password: string } };
const php = (args: string[]) =>
  execFileSync(PHP, ['tests-e2e/crm-card-lead-fixture.php', ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

let fx: Fixture;
test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

async function openBoard(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.admin.email);
  await page.locator('input[name="password"]').fill(fx.admin.password);
  await Promise.all([page.waitForURL(/dashboard/), page.locator('button[type="submit"]').click()]);
  await page.goto(`/crm/board/${fx.boardId}`);
}

async function openNewCard(page: Page) {
  await page.evaluate(() => (window as any).openAddCardModal());
  await expect(page.locator('#addCardModal.show')).toBeVisible();
}

/** Clica e devolve o texto do aviso mostrado. */
async function alertFrom(page: Page, click: () => Promise<void>): Promise<string> {
  const dialog = page.waitForEvent('dialog');
  const clicked = click();
  const d = await dialog;
  const text = d.message();
  await d.accept();
  await clicked;
  return text;
}

test('novo card só com nome e e-mail', async ({ page }, testInfo) => {
  await openBoard(page);
  await openNewCard(page);
  const create = page.locator('#addCardModal').getByRole('button', { name: 'Criar Card' });
  await page.locator('#new-card-title').fill(`Marta ${fx.u}`);
  await page.locator('#new-card-email').fill('marta-sem-arroba');
  expect(await alertFrom(page, () => create.click())).toContain('E-mail inválido');

  await page.locator('#new-card-email').fill(`marta.${fx.u}@example.test`);
  await page.waitForTimeout(400);
  await page.screenshot({ path: testInfo.outputPath('novo-card.png') });
  await Promise.all([page.waitForEvent('load'), create.click()]);

  await page.locator('.crm-card', { hasText: `Marta ${fx.u}` }).click();
  await expect(page.locator('#card-lead-email')).toHaveValue(`marta.${fx.u}@example.test`);
  await expect(page.locator('#card-phone')).toHaveValue('');
});

test('card antigo sem lead recebe o e-mail; lead repetido avisa', async ({ page }, testInfo) => {
  await openBoard(page);
  const card = page.locator(`.crm-card[data-card-id="${fx.cardId}"]`);
  const save = page.locator('#cardDetailModal').getByRole('button', { name: 'Salvar', exact: true });
  await card.click();
  await expect(page.locator('#card-lead-email')).toBeVisible();
  await page.waitForTimeout(400);
  await page.screenshot({ path: testInfo.outputPath('card-sem-lead.png') });

  await page.locator('#card-lead-email').fill(`marta.${fx.u}@example.test`);
  expect(await alertFrom(page, () => save.click())).toContain(`"Marta ${fx.u}", na coluna "Novo Lead"`);

  await page.locator('#card-lead-email').fill(`laerte.${fx.u}@example.test`);
  await Promise.all([page.waitForEvent('load'), save.click()]);
  await card.click();
  await expect(page.locator('#card-lead-email')).toHaveValue(`laerte.${fx.u}@example.test`);
  await expect(page.locator('#card-title')).toHaveValue(`Laerte ${fx.u}`);
  await expect(page.locator('#card-activities')).toContainText('card vinculado ao lead');
});

test('no celular o formulário não vaza para o lado', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 740 });
  await openBoard(page);
  await openNewCard(page);
  await expect(page.locator('#new-card-email')).toBeVisible();
  expect(await page.locator('#addCardModal').evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(0);
  // Card sem e-mail continua sendo criado como antes.
  await page.locator('#new-card-title').fill(`Sem email ${fx.u}`);
  await Promise.all([page.waitForEvent('load'), page.locator('#addCardModal').getByRole('button', { name: 'Criar Card' }).click()]);
  await expect(page.locator('.crm-card', { hasText: `Sem email ${fx.u}` })).toHaveCount(1);
});
