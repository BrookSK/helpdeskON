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

test('mesmos números do Dashboard CRM no mesmo período (na própria tela)', async ({ page }) => {
  await login(page);
  await page.goto(perfUrl());
  const sent = await perf(page, 'emails_sent').innerText();
  const leadsNew = await perf(page, 'leads_new').innerText();
  const enrolled = await perf(page, 'seq_enrolled').innerText();

  // O relatório do Dashboard CRM agora fica nesta tela; o link desce até ele.
  await page.locator('#crm-check-link').click();
  await expect(page).toHaveURL(/agenda\/dashboard.*#crm-section$/);
  await expect(page.locator('#email-totals [data-metric="sent"]')).toHaveText(sent);
  await expect(page.locator('#email-totals [data-metric="leads_new"]')).toHaveText(leadsNew);
  await expect(page.locator('#email-totals')).toContainText(`${enrolled} entraram em sequência`);
});

test('todos os blocos do Dashboard CRM ficam na Performance, sem erro de script', async ({ page }, testInfo) => {
  const errors: string[] = [];
  page.on('pageerror', e => errors.push(e.message));
  await page.setViewportSize({ width: 1366, height: 900 });
  await login(page);
  await page.goto(perfUrl());

  for (const sel of ['#crm-section', '#email-leaders', '#panel-leads', '#panel-values', '#email-panel', '#whatsapp-report',
    '#email-daily', '#email-steps', '#email-campaigns', '#email-ranking', '#email-how',
    '#emailTrendChart', '#pieChart', '#trendChart', '#meetingTrendChart', '#meetingPieChart']) {
    await expect(page.locator(sel), sel).toHaveCount(1);
  }
  // Os blocos do CRM vêm depois dos painéis da Performance
  const top = async (id: string) => (await page.locator(`#${id}`).boundingBox())!.y;
  expect(await top('crm-section')).toBeGreaterThan(await top('perf-table'));
  // Período dos e-mails = período do filtro (a fixture usa dias de 2031, todos depois de hoje: não corta)
  const [y1, m1, d1] = fx.d1.split('-'); const [y2, m2, d2] = fx.d2.split('-');
  await expect(page.locator('#crm-section-note')).toContainText(`${d1}/${m1}/${y1} a ${d2}/${m2}/${y2}`);
  await expect(page.locator('#email-daily tbody tr')).not.toHaveCount(0);
  // Os gráficos foram desenhados (Chart.js marca o canvas)
  for (const id of ['pieChart', 'trendChart', 'emailTrendChart', 'meetingTrendChart', 'meetingPieChart']) {
    await expect.poll(() => page.locator(`#${id}`).evaluate(el => (el as HTMLCanvasElement).width > 0)).toBe(true);
  }
  // Painéis do CRM recolhem como os da Performance
  await page.locator('#panel-leads .cd-toggle').click();
  await expect(page.locator('#panel-leads-body')).toBeHidden();
  expect(errors).toEqual([]);
  await page.screenshot({ path: testInfo.outputPath('performance-com-crm.png'), fullPage: true });
});

test('menu: sem "Dashboard CRM" e sem "Atividades do dia" para quem vê a Performance', async ({ page }) => {
  await login(page);
  await page.goto(perfUrl());
  await expect(page.locator('#nav-crm-dashboard')).toHaveCount(0);
  await expect(page.locator('#nav-activities')).toHaveCount(0);
  await expect(page.locator('#crm-subnav a[href$="/activities"]')).toHaveCount(0);
  await expect(page.locator('#performance-subnav a[href$="agenda/dashboard"]')).toHaveCount(1);
});

test('filtrando a pessoa, os blocos do CRM também são só dela', async ({ page }) => {
  await login(page);
  await page.goto(`${perfUrl()}&user_id=${fx.salesId}`);
  // 5 dos 6 e-mails são de leads da comercial (o outro é do lead sem responsável)
  await expect(page.locator('#email-totals [data-metric="sent"]')).toHaveText('5');
  await expect(perf(page, 'emails_sent')).toHaveText('5');
});

test('layout em painéis: Reuniões, Prospecção e e-mails, Mensagens e Fechamentos', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1366, height: 900 });
  await login(page);
  await page.goto(perfUrl());

  const [y1, m1, d1] = fx.d1.split('-'); const [y2, m2, d2] = fx.d2.split('-');
  await expect(page.locator('#cd-subtitle')).toHaveText(`${d1}/${m1}/${y1} a ${d2}/${m2}/${y2} · Equipe comercial`);

  for (const [id, title, src] of [
    ['panel-meetings', 'Reuniões', 'Fonte: Agenda'],
    ['panel-prospecting', 'Prospecção e e-mails', 'A fonte de cada número está abaixo dele'],
    ['panel-messages', 'Mensagens', 'Fonte: WhatsApp'],
    ['panel-closings', 'Fechamentos', 'Fonte: Leads fechados'],
  ]) {
    const panel = page.locator(`#${id}`);
    await expect(panel.locator('.cd-h')).toHaveText(title);
    await expect(panel.locator('.cd-src')).toHaveText(src);
  }
  // Dois por linha no desktop
  const top = async (id: string) => (await page.locator(`#${id}`).boundingBox())!.y;
  expect(Math.abs(await top('panel-meetings') - await top('panel-prospecting'))).toBeLessThan(2);
  expect(Math.abs(await top('panel-messages') - await top('panel-closings'))).toBeLessThan(2);
  expect(await top('panel-messages')).toBeGreaterThan(await top('panel-meetings'));

  // Taxa de resposta mostra a conta
  await expect(page.locator('#panel-messages')).toContainText('Calculado:');

  // Recolher e abrir um painel pela setinha
  await page.locator('#panel-meetings .cd-toggle').click();
  await expect(page.locator('#panel-meetings-body')).toBeHidden();
  await page.locator('#panel-meetings .cd-toggle').click();
  await expect(page.locator('#panel-meetings-body')).toBeVisible();

  // Atalho de período fica marcado quando bate com as datas
  await page.locator('.cd-seg a[data-preset="Mês atual"]').click();
  await expect(page.locator('.cd-seg a[data-preset="Mês atual"]')).toHaveClass(/active/);
  await page.screenshot({ path: testInfo.outputPath('dashboard-comercial-paineis.png'), fullPage: true });
});

test('filtrando a pessoa, só ela aparece e não há "Outros"', async ({ page }) => {
  await login(page);
  await page.goto(`${perfUrl()}&user_id=${fx.salesId}`);
  await expect(perf(page, 'emails_sent')).toHaveText('5');
  await expect(perf(page, 'leads_captured')).toHaveText('3');
  await expect(page.locator('#perf-table tr[data-user="0"]')).toHaveCount(0);
});
