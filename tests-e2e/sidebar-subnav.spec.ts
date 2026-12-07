import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: as subabas do menu lateral (CRM, Performance...) que a pessoa abriu continuam
 * abertas ao navegar; as que ela fechou continuam fechadas; a da página atual abre sempre.
 */
const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/sidebar-fixture.php';
type Fx = { u: string; user: { id: number; email: string; password: string } };
const php = (args: string[]) => execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

let fx: Fx;
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });
test.use({ viewport: { width: 1366, height: 900 } });

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.user.email);
  await page.locator('input[name="password"]').fill(fx.user.password);
  await Promise.all([page.waitForURL(u => !/login/.test(u.pathname)), page.locator('button[type="submit"]').click()]);
}

test('subabas abertas continuam abertas ao navegar', async ({ page }) => {
  await login(page);
  await page.goto('/dashboard');
  const crm = page.locator('#crm-subnav');
  const perf = page.locator('#performance-subnav');

  // Primeira visita: fechadas, como o servidor manda
  await expect(crm).toBeHidden();
  await expect(perf).toBeHidden();

  // Abre as duas e navega por um link do menu
  await page.locator('.crm-caret').click();
  await page.locator('.performance-caret').click();
  await expect(crm).toBeVisible();
  await expect(perf).toBeVisible();
  await Promise.all([page.waitForURL(/agenda\/dashboard/), perf.locator('a[href$="agenda/dashboard"]').click()]);
  await expect(crm, 'CRM aberto antes continua aberto').toBeVisible();
  await expect(page.locator('.crm-caret')).not.toHaveClass(/collapsed-caret/);
  await expect(perf).toBeVisible();

  // Volta para uma página fora das duas seções: continuam abertas
  await page.goto('/dashboard');
  await expect(crm).toBeVisible();
  await expect(perf).toBeVisible();

  // Fecha a Performance: fica fechada na próxima página, o CRM segue aberto
  await page.locator('.performance-caret').click();
  await expect(perf).toBeHidden();
  await page.reload();
  await expect(perf).toBeHidden();
  await expect(page.locator('.performance-caret')).toHaveClass(/collapsed-caret/);
  await expect(crm).toBeVisible();
});

test('a seção da página atual abre mesmo se foi fechada antes', async ({ page }) => {
  await login(page);
  await page.goto('/crm');
  const crm = page.locator('#crm-subnav');
  await expect(crm).toBeVisible();
  await page.locator('.crm-caret').click();
  await expect(crm).toBeHidden();
  await page.goto('/dashboard');
  await expect(crm, 'fechada pela pessoa').toBeHidden();
  await page.goto('/crm');
  await expect(crm, 'página do CRM: a seção abre').toBeVisible();
});
