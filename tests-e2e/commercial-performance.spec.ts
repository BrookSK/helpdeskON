import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: Dashboard de Performance Comercial com os MESMOS números do Dashboard CRM
 * (e das telas Sequências / Prospecção automática) para o mesmo período.
 * Dados: 3 leads de uma comercial + 1 lead sem responsável, todos captados por
 * uma campanha e inscritos numa sequência; 6 e-mails enviados (1 respondido).
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/commercial-performance-fixture.php';

type Fixture = { u: string; d1: string; d2: string; salesId: number; admin: { id: number; email: string; password: string } };
function php(args: string[]): string {
  return execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}

let fx: Fixture;
test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.admin.email);
  await page.locator('input[name="password"]').fill(fx.admin.password);
  await Promise.all([page.waitForURL(/dashboard/), page.locator('button[type="submit"]').click()]);
}

const perfUrl = () => `/agenda/dashboard?start=${fx.d1}&end=${fx.d2}`;
const perf = (page: Page, key: string) => page.locator(`#prosp-totals [data-metric="${key}"]`);

test('cartões de prospecção e linha "Outros" fecham com o total', async ({ page }, testInfo) => {
  await login(page);
  await page.goto(perfUrl());

  await expect(perf(page, 'leads_captured')).toHaveText('4');
  await expect(perf(page, 'seq_enrolled')).toHaveText('4');
  await expect(perf(page, 'leads_new')).toHaveText('4');
  await expect(perf(page, 'emails_sent')).toHaveText('6');
  await expect(perf(page, 'emails_breakdown')).toContainText('6 por sequência · 0 manuais');
  await expect(perf(page, 'emails_replied')).toHaveText('1');

  // A comercial aparece por nome; o lead sem responsável vai para "Outros".
  const sales = page.locator(`#perf-table tr[data-user="${fx.salesId}"]`);
  await expect(sales).toContainText(`E2E Perf Comercial ${fx.u}`);
  await expect(sales.locator('[data-col="leads_captured"]')).toHaveText('3');
  await expect(sales.locator('[data-col="seq_enrolled"]')).toHaveText('3');
  await expect(sales.locator('[data-col="emails_sent"]')).toHaveText('5');
  await expect(sales.locator('[data-col="emails_replied"]')).toHaveText('1');

  const others = page.locator('#perf-table tr[data-user="0"]');
  await expect(others).toContainText('Outros');
  await expect(others.locator('[data-col="leads_captured"]')).toHaveText('1');
  await expect(others.locator('[data-col="emails_sent"]')).toHaveText('1');
  await page.screenshot({ path: testInfo.outputPath('performance-comercial.png'), fullPage: true });
});

test('mesmos números do Dashboard CRM no mesmo período (pelo link da tela)', async ({ page }) => {
  await login(page);
  await page.goto(perfUrl());
  const sent = await perf(page, 'emails_sent').innerText();
  const leadsNew = await perf(page, 'leads_new').innerText();
  const enrolled = await perf(page, 'seq_enrolled').innerText();

  await Promise.all([page.waitForURL(/crm\/dashboard/), page.locator('#crm-check-link').click()]);
  await expect(page).toHaveURL(new RegExp(`start=${fx.d1}&end=${fx.d2}`));
  await expect(page.locator('#email-totals [data-metric="sent"]')).toHaveText(sent);
  await expect(page.locator('#email-totals [data-metric="leads_new"]')).toHaveText(leadsNew);
  await expect(page.locator('#email-totals')).toContainText(`${enrolled} entraram em sequência`);
});

test('filtrando a pessoa, só ela aparece e não há "Outros"', async ({ page }) => {
  await login(page);
  await page.goto(`${perfUrl()}&user_id=${fx.salesId}`);
  await expect(perf(page, 'emails_sent')).toHaveText('5');
  await expect(perf(page, 'leads_captured')).toHaveText('3');
  await expect(page.locator('#perf-table tr[data-user="0"]')).toHaveCount(0);
});
