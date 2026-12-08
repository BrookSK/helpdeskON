import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: RDO (/rdo) troca de visão Calendário / Kanban / Lista e botão "Finalizar todos".
 * Antes havia uma segunda tabela com o mesmo id "rdo-tbody" sempre visível:
 * a lista aparecia em qualquer visão e a visão Lista ficava vazia.
 * O clique em "Finalizar todos" é cancelado aqui de propósito: o E2E roda no banco
 * local (helpdesk_on) e confirmar alteraria todos os RDOs reais. A gravação em si
 * é coberta pelo PHPUnit (DailyReportTest::testFinalizarTodos...).
 */
const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/rdo-views-fixture.php';
type Fx = { u: string; title: string; company: string; reportId: number; user: { id: number; email: string; password: string } };
const php = (args: string[]) => execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

let fx: Fx;
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.user.email);
  await page.locator('input[name="password"]').fill(fx.user.password);
  await Promise.all([page.waitForURL(u => !/login/.test(u.pathname)), page.locator('button[type="submit"]').click()]);
}

test('Calendário, Kanban e Lista mostram só a visão escolhida', async ({ page }, testInfo) => {
  const errors: string[] = [];
  page.on('pageerror', e => errors.push(e.message));
  await page.setViewportSize({ width: 1366, height: 900 });
  await login(page);
  await page.goto('/rdo');

  // Filtra pelo relatório criado na fixture (o banco local tem outros RDOs).
  const listed = page.waitForResponse(r => r.url().includes('/rdo/list') && r.url().includes(fx.u));
  await page.locator('#f-search').fill(fx.title);
  await listed;

  const cal = page.locator('#rdo-calendar-view');
  const kan = page.locator('#rdo-kanban-view');
  const list = page.locator('#rdo-list-view');

  // Só existe uma tabela de lista na página.
  await expect(page.locator('[id="rdo-tbody"]')).toHaveCount(1);

  // Calendário (padrão): evento do dia visível, lista e kanban escondidos.
  await expect(cal).toBeVisible();
  await expect(kan).toBeHidden();
  await expect(list).toBeHidden();
  await expect(page.locator('#rdo-calendar-container .rdo-cal-event', { hasText: fx.company })).toBeVisible();

  // Kanban
  await page.locator('#rdo-view-toggle button[data-view="kanban"]').click();
  await expect(kan).toBeVisible();
  await expect(cal).toBeHidden();
  await expect(list).toBeHidden();
  await expect(page.locator('#rdo-kanban-board .rdo-card', { hasText: fx.title })).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath('rdo-kanban.png'), fullPage: true });

  // Lista
  await page.locator('#rdo-view-toggle button[data-view="list"]').click();
  await expect(list).toBeVisible();
  await expect(cal).toBeHidden();
  await expect(kan).toBeHidden();
  await expect(page.locator('#rdo-tbody tr', { hasText: fx.title })).toBeVisible();

  // Volta para o Calendário
  await page.locator('#rdo-view-toggle button[data-view="calendar"]').click();
  await expect(cal).toBeVisible();
  await expect(list).toBeHidden();

  // Na aba Pendências as visões de relatório somem.
  await page.locator('#tab-pendencias-btn').click();
  await expect(page.locator('#tab-pendencias')).toBeVisible();
  await expect(cal).toBeHidden();
  await page.locator('#tab-relatorios-btn').click();
  await expect(cal).toBeVisible();

  expect(errors).toEqual([]);
});

test('Finalizar todos pede confirmação e não altera nada se cancelar', async ({ page }) => {
  await page.setViewportSize({ width: 1366, height: 900 });
  await login(page);
  await page.goto('/rdo');

  const btn = page.locator('#btn-finalize-all');
  await expect(btn).toBeVisible();
  await expect(btn).toHaveText(/Finalizar todos/);

  let posted = false;
  page.on('request', r => { if (r.url().includes('/rdo/finalizeAll')) posted = true; });
  let message = '';
  page.once('dialog', d => { message = d.message(); d.dismiss(); });
  await btn.click();
  await expect.poll(() => message).toContain('TODOS');
  expect(posted).toBe(false);

  // O RDO da fixture continua em andamento.
  const listed = page.waitForResponse(r => r.url().includes('/rdo/list') && r.url().includes(fx.u));
  await page.locator('#f-search').fill(fx.title);
  await listed;
  await page.locator('#rdo-view-toggle button[data-view="list"]').click();
  await expect(page.locator('#rdo-tbody tr', { hasText: fx.title })).toContainText('Em andamento');
});
