import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: séries recorrentes no Planejamento (change recorrencia-serie-e-reunioes-no-planejamento).
 * - O Kanban mostra um card só da série mensal "Pagar boleto", com o selo.
 * - Concluir o card faz a próxima ocorrência entrar no lugar.
 * - O card mostra a série; Excluir pergunta o escopo e "Toda a série" apaga tudo.
 * - Reuniões da Agenda abrem para editar e excluir pelo Planejamento.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/recurrence-series-fixture.php';

type Fixture = { u: string; userId: number; email: string; password: string; cardGroup: string; cardTitle: string; meetingGroup: string; meetingTitle: string };
type Rows = { cards: { id: number; status: string; title: string }[]; meetings: { id: number; title: string; status: string }[] };

const php = (args: string[]) => execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
const rows = (): Rows => JSON.parse(php(['rows', JSON.stringify(fx)]));

let fx: Fixture;
test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.email);
  await page.locator('input[name="password"]').fill(fx.password);
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.locator('button[type="submit"]').click()]);
}

test('Kanban mostra a série como um card só e concluir traz a próxima', async ({ page }) => {
  const ids = rows().cards.map((c) => Number(c.id));
  expect(ids).toHaveLength(4);

  await login(page);
  await page.goto('/planning');
  const series = page.locator('#kanban-view .planning-card', { hasText: fx.cardTitle });
  await expect(series).toHaveCount(1);
  await expect(series).toHaveAttribute('data-id', String(ids[0]));
  await expect(series).toContainText('Recorrente · todo mês · 0/4 feitas');

  // Conclui pelo card: a ocorrência de janeiro sai e a de fevereiro entra.
  await series.click();
  await expect(page.locator('#cardDetailModal')).toBeVisible();
  await page.locator('#detail-status').selectOption('completed');
  await page.locator('#cardDetailModal button.d-lg-inline-block:has-text("Salvar")').click();
  await expect(page.locator('#pl-series-toast')).toContainText('Feito!');
  await expect(page.locator('#pl-series-toast')).toContainText(`#${ids[1]}`);
  await expect(page.locator(`#kanban-view .planning-card[data-id="${ids[0]}"]`)).toHaveCount(0);
  const next = page.locator(`#kanban-view .kanban-list[data-status="open"] .planning-card[data-id="${ids[1]}"]`);
  await expect(next).toBeVisible();
  await expect(next).toContainText('1/4 feitas');
  expect(rows().cards.map((c) => c.status)).toEqual(['completed', 'open', 'open', 'open']);

  // Recarregando, continua um card só.
  await page.reload();
  await expect(page.locator('#kanban-view .planning-card', { hasText: fx.cardTitle })).toHaveCount(1);
});

test('card mostra a série e Excluir "Toda a série" apaga todas as ocorrências', async ({ page }) => {
  await login(page);
  await page.goto('/planning');
  await page.locator('#kanban-view .planning-card', { hasText: fx.cardTitle }).click();

  const block = page.locator('#detail-series');
  await expect(block).toContainText('Recorrente · todo mês');
  await expect(block).toContainText('1 de 4 feitas');
  await expect(block.locator('.pl-series-item')).toHaveCount(4);
  await expect(block.locator('.pl-series-item.is-done')).toHaveCount(1);
  await expect(block.locator('.pl-series-item.is-here')).toContainText('(esta)');
  await page.screenshot({ path: 'tests-e2e/.artifacts/recurrence-card.png' });

  await page.locator('#cardDetailModal button:has-text("Excluir"):not(:has-text("Permanente"))').first().click();
  const dlg = page.locator('#recurrenceScopeModal');
  await expect(dlg).toBeVisible();
  await expect(dlg).toContainText('faz parte de uma série');
  await page.screenshot({ path: 'tests-e2e/.artifacts/recurrence-scope.png' });
  await Promise.all([page.waitForEvent('load'), dlg.locator('[data-rs="all"]').click()]);

  await expect(page.locator('#kanban-view .planning-card', { hasText: fx.cardTitle })).toHaveCount(0);
  expect(rows().cards).toHaveLength(0);
});

test('reunião abre para editar e excluir pelo Planejamento', async ({ page }) => {
  await login(page);
  await page.goto('/planning');

  // "Suas próximas reuniões": clicar abre o formulário da Agenda.
  const item = page.locator('#upcoming-meetings .um-item', { hasText: fx.meetingTitle }).first();
  await item.click();
  const modal = page.locator('#meetingModal');
  await expect(modal).toBeVisible();
  await expect(page.locator('#mt-title')).toHaveValue(fx.meetingTitle);
  await page.locator('#mt-title').fill(fx.meetingTitle + ' editada');
  await Promise.all([page.waitForEvent('load'), modal.locator('button:has-text("Salvar")').click()]);

  const r1 = rows().meetings;
  expect(r1[0].title).toBe(fx.meetingTitle + ' editada');
  expect(r1[1].title).toBe(fx.meetingTitle);

  // Calendário: o detalhe da reunião tem Editar e Excluir.
  await page.locator('[data-view="calendar"]').click();
  const chip = page.locator('.cal-ext-meeting', { hasText: fx.meetingTitle + ' editada' }).first();
  await chip.click();
  const info = page.locator('#calInfoModal');
  await expect(info).toBeVisible();
  await expect(info).toContainText('Reunião recorrente');
  await expect(info.locator('button:has-text("Editar")')).toBeVisible();
  await page.screenshot({ path: 'tests-e2e/.artifacts/recurrence-meeting-info.png' });

  // Excluir só esta: as outras duas da série continuam.
  await info.locator('button:has-text("Excluir")').click();
  const dlg = page.locator('#recurrenceScopeModal');
  await expect(dlg).toBeVisible();
  await dlg.locator('[data-rs="this"]').click();
  await expect.poll(() => rows().meetings.length).toBe(2);
  await expect(page.locator('.cal-ext-meeting', { hasText: fx.meetingTitle + ' editada' })).toHaveCount(0);
  expect(rows().meetings.every((m) => m.title === fx.meetingTitle)).toBe(true);
});
