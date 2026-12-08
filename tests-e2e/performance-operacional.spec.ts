import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: Performance Operacional (tickets/performance) no mesmo layout de painéis do
 * Dashboard Comercial (agenda/dashboard): cabeçalho com período e pessoa, atalhos de
 * período, painéis recolhíveis e o comparativo por profissional.
 * Usa a fixture do menu (só cria um administrador).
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

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.user.email);
  await page.locator('input[name="password"]').fill(fx.user.password);
  await Promise.all([page.waitForURL(u => !/login/.test(u.pathname)), page.locator('button[type="submit"]').click()]);
}

test('layout em painéis igual ao Dashboard Comercial', async ({ page }, testInfo) => {
  const errors: string[] = [];
  page.on('pageerror', e => errors.push(e.message));
  await page.setViewportSize({ width: 1366, height: 900 });
  await login(page);
  await page.goto('/tickets/performance');

  // Cabeçalho: período e pessoa
  await expect(page.locator('h4.cd-title')).toContainText('Performance Operacional');
  await expect(page.locator('#cd-subtitle')).toHaveText(/^\d{2}\/\d{2}\/\d{4} a \d{2}\/\d{2}\/\d{4} · Toda a equipe$/);

  // Atalhos de período: o padrão é o mês atual
  await expect(page.locator('.cd-seg a[data-preset="Mês atual"]')).toHaveClass(/active/);
  await expect(page.locator('#cd-user')).toBeVisible();

  // Painéis com título e fonte
  for (const [id, title] of [['panel-tickets', 'Demandas'], ['panel-times', 'Tempos médios'], ['panel-status', 'Distribuição por status']]) {
    await expect(page.locator(`#${id} .cd-h`)).toHaveText(title);
    await expect(page.locator(`#${id} .cd-src`)).not.toBeEmpty();
  }
  await expect(page.locator('#panel-tickets [data-metric="admitted"]')).toHaveText(/^\d+$/);
  await expect(page.locator('#panel-tickets [data-metric="completion_rate"]')).toHaveText(/^(—|[\d.]+%)$/);
  await expect(page.locator('#panel-times [data-metric="avg_total"]')).toHaveText(/^(—|[\d.]+[hd])$/);

  // Dois painéis por linha no desktop
  const top = async (id: string) => (await page.locator(`#${id}`).boundingBox())!.y;
  expect(Math.abs(await top('panel-tickets') - await top('panel-times'))).toBeLessThan(2);

  // Recolher e abrir pela setinha
  await page.locator('#panel-times .cd-toggle').click();
  await expect(page.locator('#panel-times-body')).toBeHidden();
  await page.locator('#panel-times .cd-toggle').click();
  await expect(page.locator('#panel-times-body')).toBeVisible();

  // Comparativo por profissional com as mesmas colunas de antes
  await expect(page.locator('#perf-op-table thead th')).toHaveText([
    'Profissional', 'Admitidos', 'Concluídos', 'Pendentes', 'Atrasados', 'Conclusão', 'T. Admissão', 'T. Tratamento', 'T. Total',
  ]);

  // Atalho "Mês passado" troca o período e fica marcado
  await page.locator('.cd-seg a[data-preset="Mês passado"]').click();
  await expect(page.locator('.cd-seg a[data-preset="Mês passado"]')).toHaveClass(/active/);

  expect(errors).toEqual([]);
  await page.screenshot({ path: testInfo.outputPath('performance-operacional.png'), fullPage: true });
});

test('painel inicial em painéis e subabas verdes no sistema', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1366, height: 900 });
  await login(page);
  await page.goto('/dashboard');
  await expect(page.locator('h4.cd-title')).toHaveText('Painel Administrativo');
  for (const id of ['panel-active', 'panel-people', 'panel-overdue', 'panel-latest']) {
    await expect(page.locator(`#${id}`)).toBeVisible();
  }
  await expect(page.locator('#panel-active [data-metric="active_total"]')).toHaveText(/^\d+$/);
  await page.screenshot({ path: testInfo.outputPath('dashboard-admin.png'), fullPage: true });

  // Subaba ativa (nav-pills) no verde da marca, não no azul do Bootstrap
  await page.goto('/crm/leads');
  const bg = await page.locator('#leads-tabs .nav-link.active').evaluate(el => getComputedStyle(el).backgroundColor);
  expect(bg).toBe('rgb(0, 191, 166)');

  // RDO: resumo em painel e troca de visão no formato dos atalhos
  await page.goto('/rdo');
  await expect(page.locator('#rdo-stats .cd-h')).toHaveText('Relatórios');
  await expect(page.locator('#rdo-view-toggle.cd-seg button.active')).toHaveAttribute('data-view', 'calendar');
  await page.locator('#rdo-view-toggle button[data-view="list"]').click();
  await expect(page.locator('#rdo-view-toggle button[data-view="list"]')).toHaveClass(/active/);
  await page.screenshot({ path: testInfo.outputPath('rdo.png'), fullPage: true });
});
