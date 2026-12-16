import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/** E2E da revisão de posts (change marketing-revisao-aprovacao): prévia, decisão, permissão e link após o login. */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const php = (args: string[]) => execFileSync(PHP, ['tests-e2e/marketing-review-fixture.php', ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().replace(/^\uFEFF/, '').trim();

type Fx = { u: string; pass: string; first: number; second: number; other: number };
let fx: Fx;
test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

const item = (id: number) => JSON.parse(php(['item', String(id)]));

async function fillLogin(page: Page, role: string) {
  await page.locator('input[name="email"]').fill(`e2e_rev_${role}_${fx.u}@example.test`);
  await page.locator('input[name="password"]').fill(fx.pass);
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.locator('button[type="submit"]').click()]);
}

test('marketing edita o próprio post e só vê o dos outros', async ({ page }) => {
  await page.goto('/login');
  await fillLogin(page, 'marketing');
  await page.goto(`/marketing/review/${fx.second}`);
  await expect(page.locator('[data-act="approve"]')).toHaveCount(0);
  await expect(page.locator('#rev-stage .mk-card')).toContainText(`on_rev_${fx.u}`);
  await page.locator('#rev-copy').fill(`Legenda nova ${fx.u}`);
  await expect(page.locator('#rev-stage')).toContainText(`Legenda nova ${fx.u}`);
  await Promise.all([page.waitForEvent('load'), page.locator('[data-act="save"]').click()]);
  expect(item(fx.second).copy).toBe(`Legenda nova ${fx.u}`);
  expect(item(fx.second).status).toBe('aguardando_aprovacao');

  await page.goto(`/marketing/review/${fx.other}`);
  await expect(page.locator('#rev-copy')).toBeDisabled();
  await expect(page.locator('#rev-actions button')).toHaveCount(0);
});

test('administrador abre o link, entra, aprova e segue para o próximo', async ({ page }) => {
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(e.message));

  await page.goto(`/marketing/review/${fx.first}?from=aprovacoes`);
  await expect(page).toHaveURL(/login/);
  await fillLogin(page, 'super_admin');
  await expect(page).toHaveURL(new RegExp(`marketing/review/${fx.first}\\?from=aprovacoes`));

  await expect(page.locator('#rev-stage img[data-att]')).toBeVisible();
  await expect(page.locator('#rev-stage .mk-media')).toHaveAttribute('style', /1080\s*\/\s*1350/);
  await page.screenshot({ path: 'tests-e2e/.artifacts/marketing-review.png', fullPage: true });

  await page.locator('[data-act="approve"]').click();
  await expect(page).toHaveURL(new RegExp(`marketing/review/${fx.second}`));
  expect(item(fx.first).status).toBe('aprovado');

  // Pedir ajustes exige o texto.
  await page.locator('[data-act="changes"]').click();
  await page.locator('#rev-notes-ok').click();
  await expect(page.locator('#rev-notes')).toHaveClass(/is-invalid/);
  await page.locator('#rev-notes').fill('Trocar a chamada');
  await page.locator('#rev-notes-ok').click();
  await expect(page).not.toHaveURL(new RegExp(`marketing/review/${fx.second}`));
  expect(item(fx.second)).toMatchObject({ status: 'em_producao', review_notes: 'Trocar a chamada' });
  expect(errors).toEqual([]);
});

test('o calendário abre a revisão e os avisos mostram quem recebe', async ({ page }) => {
  await page.goto('/login');
  await fillLogin(page, 'super_admin');
  await page.goto('/marketing?tab=em_producao');
  await page.locator('.mkt-card', { hasText: `Segundo ${fx.u}` }).click();
  await expect(page).toHaveURL(new RegExp(`marketing/review/${fx.second}\\?from=em_producao`));
  await page.locator('#rev-back').click();
  await expect(page.locator('[data-tab="em_producao"]')).toHaveClass(/active/);

  await page.locator('button', { hasText: 'Avisos de aprovação' }).click();
  const row = page.locator('#alerts-list .form-check', { hasText: `E2E super_admin ${fx.u}` });
  await expect(row).toContainText('sem telefone');
  await page.locator('#alertsModal button', { hasText: 'Testar' }).click();
  await expect(page.locator('#alerts-msg')).toContainText('não tem telefone cadastrado');
  await page.screenshot({ path: 'tests-e2e/.artifacts/marketing-alerts.png' });
});

test('no celular a prévia vem primeiro e nada vaza para o lado', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/login');
  await fillLogin(page, 'super_admin');
  await page.goto(`/marketing/review/${fx.other}?from=aprovacoes`);
  const stage = await page.locator('#rev-stage').boundingBox();
  const title = await page.locator('#rev-title').boundingBox();
  expect(stage!.y).toBeLessThan(title!.y);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
  await page.screenshot({ path: 'tests-e2e/.artifacts/marketing-review-mobile.png' });
});
