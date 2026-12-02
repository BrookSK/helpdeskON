import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: Indisponibilidade por pessoa.
 * - Registrar pelo modal (horário e dia inteiro), com validação de erro.
 * - Mural "Quem está indisponível" no topo do Planejamento (inclui "Agora").
 * - Calendário: bloco cinza na visão Dia, faixa "dia todo", chip no Mês.
 * - Excluir pelo calendário; cada pessoa só exclui as próprias; todos veem o mural.
 * - Celular: botão "Indisponível", mural e modal sem rolagem lateral.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/unavailability-fixture.php';

type U = { id: number; email: string; password: string; name: string };
type Fixture = { u: string; admin: U; analyst: U };
type Row = {
  id: number; user_id: number; all_day: number; start_at: string; end_at: string; reason: string | null;
  repeat_days: string | null; repeat_until: string | null;
};

function php(args: string[]): string {
  return execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}
const rows = (): Row[] => JSON.parse(php(['rows', JSON.stringify(fx)]));

let fx: Fixture;

test.use({ timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.beforeEach(() => { php(['clear', JSON.stringify(fx)]); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

async function login(page: Page, user: U) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(user.email);
  await page.locator('input[name="password"]').fill(user.password);
  await Promise.all([page.waitForURL(u => !/login/.test(u.pathname)), page.locator('button[type="submit"]').click()]);
}

/** O app exige o token CSRF em todo POST (o navegador o envia sozinho; chamadas diretas à API precisam do header). */
async function csrfHeaders(page: Page) {
  const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
  return { 'X-CSRF-Token': token || '' };
}

const pad = (n: number) => String(n).padStart(2, '0');
const ymd = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const TODAY = () => ymd(new Date());

/** Preenche e envia o formulário do modal já aberto. */
async function fillForm(page: Page, f: {
  start?: string; startTime?: string; end?: string; endTime?: string; allDay?: boolean; reason?: string;
  repeat?: string; days?: number[]; until?: string;
}) {
  if (f.allDay) await page.locator('#unavail-allday').check();
  if (f.repeat) await page.locator('#unavail-repeat').selectOption(f.repeat);
  for (const d of f.days || []) await page.locator(`#unavail-day-${d}`).check();
  if (f.until) await page.locator('#unavail-repeat-until').fill(f.until);
  if (f.start) await page.locator('#unavail-start-date').fill(f.start);
  if (f.startTime) await page.locator('#unavail-start-time').fill(f.startTime);
  if (f.end) await page.locator('#unavail-end-date').fill(f.end);
  if (f.endTime) await page.locator('#unavail-end-time').fill(f.endTime);
  if (f.reason) await page.locator('#unavail-reason').fill(f.reason);
  await page.locator('#unavail-submit').click();
}

async function waitModal(page: Page, id: string) {
  await expect(page.locator(`#${id}.show`)).toBeVisible();
  await expect.poll(() => page.locator(`#${id}`).evaluate(el => {
    const dialog = el.querySelector('.modal-dialog') as HTMLElement;
    return getComputedStyle(el).opacity === '1' && getComputedStyle(dialog).transform === 'none';
  })).toBe(true);
}

async function openCalendarDay(page: Page) {
  await page.locator('#view-toggle [data-view="calendar"]').click();
  await expect(page.locator('#calendar-view')).toBeVisible();
  await page.locator('#cal-mode-toggle [data-mode="day"]').click();
  await expect(page.locator('#calendar-container .tg-wrap')).toBeVisible();
}

test.describe('desktop', () => {
  test.use({ viewport: { width: 1366, height: 800 } });

  test('registrar pelo modal: lista, mural "Agora" e gravação no banco', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning');
    await expect(page.locator('#unavail-board')).toHaveCount(0);

    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');
    await expect(page.locator('#unavail-start-date')).toHaveValue(TODAY());
    await expect(page.locator('#unavail-list')).toContainText('Nenhuma indisponibilidade');

    // Cobre o dia todo de hoje, em horário, para estar "agora" a qualquer hora do teste.
    await fillForm(page, { startTime: '00:00', endTime: '23:59', reason: `E2E consulta ${fx.u}` });
    await expect(page.locator('#unavail-list')).toContainText(`E2E consulta ${fx.u}`);
    await expect(page.locator('#unavail-list')).toContainText('00:00–23:59');
    await expect(page.locator('#unavail-form-error')).toBeHidden();

    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({ user_id: fx.admin.id, all_day: 0, reason: `E2E consulta ${fx.u}` });
    expect(saved[0].start_at).toBe(`${TODAY()} 00:00:00`);
    expect(saved[0].end_at).toBe(`${TODAY()} 23:59:00`);

    // Fechar o modal recarrega a página e o mural aparece no topo, destacando "Agora".
    await page.locator('#unavailModal .btn-close').click();
    const board = page.locator('#unavail-board');
    await expect(board).toBeVisible();
    await expect(board.locator('.ub-item.is-now')).toHaveCount(1);
    await expect(board.locator('.ub-day')).toHaveText('Agora');
    await expect(board.locator('.ub-name')).toHaveText(fx.admin.name);
    await expect(board.locator('.ub-reason')).toHaveText(`E2E consulta ${fx.u}`);
    await expect(board.locator('.ub-range')).toHaveText('00:00–23:59');
  });

  test('validação: fim antes do início mostra o erro e não grava', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');

    await fillForm(page, { startTime: '15:00', endTime: '14:00' });
    await expect(page.locator('#unavail-form-error')).toContainText('fim precisa ser depois do início');
    expect(rows()).toHaveLength(0);

    // Sem horário de fim o navegador barra o envio (campo obrigatório).
    await page.locator('#unavail-end-time').fill('');
    await page.locator('#unavail-submit').click();
    expect(rows()).toHaveLength(0);
  });

  test('dia inteiro: esconde as horas, grava 00:00–23:59:59 e aparece na faixa "dia todo"', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');

    await page.locator('#unavail-allday').check();
    await expect(page.locator('#unavail-start-time')).toBeHidden();
    await expect(page.locator('#unavail-end-time')).toBeHidden();
    await fillForm(page, { reason: `E2E férias ${fx.u}` });
    await expect(page.locator('#unavail-list')).toContainText('dia todo');

    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({ all_day: 1 });
    expect(saved[0].start_at).toBe(`${TODAY()} 00:00:00`);
    expect(saved[0].end_at).toBe(`${TODAY()} 23:59:59`);

    await page.locator('#unavailModal .btn-close').click();
    await expect(page.locator('#unavail-board .ub-range')).toHaveText('dia todo');

    await openCalendarDay(page);
    await expect(page.locator('#calendar-container .tg-allday-band .cal-ext-unavail')).toContainText(fx.admin.name);
    await expect(page.locator('#calendar-container .tg-ev.ev-unavail')).toHaveCount(0);
  });

  test('calendário: bloco cinza na visão Dia, chip no Mês, e excluir pelo detalhe', async ({ page }, testInfo) => {
    php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 16:30:00`, `${TODAY()} 20:00:00`, `E2E bloco ${fx.u}`]);
    await login(page, fx.admin);
    await page.goto('/planning');

    // Mês: chip com o nome e o horário.
    await page.locator('#view-toggle [data-view="calendar"]').click();
    const chip = page.locator('#calendar-container .cal-ext-unavail');
    await expect(chip).toHaveCount(1);
    await expect(chip).toContainText(fx.admin.name);
    await expect(chip).toContainText('16:30–20:00');

    // Dia: bloco posicionado no horário (16:30 a 20:00 = 3,5 h).
    await page.locator('#cal-mode-toggle [data-mode="day"]').click();
    const block = page.locator('#calendar-container .tg-ev.ev-unavail');
    await expect(block).toHaveCount(1);
    await expect(block).toContainText('16:30–20:00');
    await expect(block).toContainText(`${fx.admin.name} · indisponível`);
    await expect(block).toContainText(`E2E bloco ${fx.u}`);
    const box = await block.boundingBox();
    expect(Math.round(box!.height)).toBeGreaterThan(3 * 48 - 6);   // ~3,5 h * 48 px/h
    await page.screenshot({ path: testInfo.outputPath('indisponibilidade-dia.png') });

    // Detalhe + excluir.
    await block.click();
    await waitModal(page, 'calInfoModal');
    await expect(page.locator('#calInfoBody')).toContainText('16:30–20:00');
    await expect(page.locator('#calInfoBody')).toContainText(`E2E bloco ${fx.u}`);
    page.once('dialog', d => d.accept());
    await page.locator('#calInfoFooter').getByRole('button', { name: /Excluir/ }).click();
    await expect(page.locator('#calendar-container .tg-ev.ev-unavail')).toHaveCount(0);
    await expect.poll(() => rows().length).toBe(0);
  });

  test('vários dias: o bloco é recortado por dia (18:00 → 09:00 do dia seguinte)', async ({ page }) => {
    const d1 = new Date(); const d2 = new Date(d1.getTime() + 86400000);
    php(['seed', JSON.stringify(fx), String(fx.admin.id), `${ymd(d1)} 18:00:00`, `${ymd(d2)} 09:00:00`, `E2E virada ${fx.u}`]);
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#view-toggle [data-view="calendar"]').click();
    await page.locator('#cal-mode-toggle [data-mode="week"]').click();
    await expect(page.locator('#calendar-container .tg-wrap')).toBeVisible();

    // Dois blocos na semana (um por dia coberto), exceto se hoje for o último dia da semana (sábado).
    const n = await page.locator('#calendar-container .tg-ev.ev-unavail').count();
    expect(n).toBe(d1.getDay() === 6 ? 1 : 2);
    await expect(page.locator('#calendar-container .tg-ev.ev-unavail').first()).toContainText('18:00–24:00');
  });

  test('permissões: analista vê o mural do admin, não vê nem exclui a indisponibilidade dele', async ({ page, browser }) => {
    const adminRow = Number(php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 00:00:00`, `${TODAY()} 23:59:00`, `E2E do admin ${fx.u}`]));

    const ctx = await browser.newContext({ timezoneId: 'America/Sao_Paulo', viewport: { width: 1366, height: 800 } });
    const ap = await ctx.newPage();
    await login(ap, fx.analyst);
    await ap.goto('/planning');

    // Todos veem o mural da equipe.
    await expect(ap.locator('#unavail-board .ub-name')).toHaveText(fx.admin.name);

    // O modal do analista não tem o seletor de pessoa e a lista traz só as dele (nenhuma).
    await ap.locator('#btn-unavail').click();
    await waitModal(ap, 'unavailModal');
    await expect(ap.locator('#unavail-user')).toHaveCount(0);
    await expect(ap.locator('#unavail-list')).toContainText('Nenhuma indisponibilidade');

    // Tentar excluir a do admin pela API: negado, e o registro continua lá.
    const h = await csrfHeaders(ap);
    const del = await ap.request.post(`/planning/deleteUnavailability/${adminRow}`, { headers: h });
    expect(del.status()).toBe(403);
    expect(rows().map(r => r.id)).toContain(adminRow);

    // Tentar registrar "para outra pessoa": vale sempre para quem enviou.
    const post = await ap.request.post('/planning/unavailabilities', {
      headers: h,
      form: { user_id: String(fx.admin.id), start_date: TODAY(), start_time: '10:00', end_time: '11:00', reason: `E2E analista ${fx.u}` },
    });
    expect(post.ok()).toBe(true);
    const mine = rows().filter(r => r.reason === `E2E analista ${fx.u}`);
    expect(mine).toHaveLength(1);
    expect(mine[0].user_id).toBe(fx.analyst.id);

    // E ele consegue excluir a própria.
    const own = await ap.request.post(`/planning/deleteUnavailability/${mine[0].id}`, { headers: h });
    expect(own.ok()).toBe(true);
    expect(rows().filter(r => r.reason === `E2E analista ${fx.u}`)).toHaveLength(0);
    await ctx.close();

    // O super_admin exclui a de qualquer um (a do próprio admin, aqui) e o seletor de pessoa existe.
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');
    await expect(page.locator('#unavail-user')).toBeVisible();
    const delAdmin = await page.request.post(`/planning/deleteUnavailability/${adminRow}`, { headers: await csrfHeaders(page) });
    expect(delAdmin.ok()).toBe(true);
    expect(rows()).toHaveLength(0);
  });

  test('super_admin registra para outra pessoa', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');
    await page.locator('#unavail-user').selectOption(String(fx.analyst.id));
    // Janela do dia todo: a lista só mostra o que ainda não terminou, então não pode depender da hora em que o teste roda.
    await fillForm(page, { startTime: '00:00', endTime: '23:59', reason: `E2E para o analista ${fx.u}` });
    await expect(page.locator('#unavail-list')).toContainText(fx.analyst.name);
    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0].user_id).toBe(fx.analyst.id);
  });

  test('editar pelo modal: carrega os dados, salva as mudanças e o cancelar volta ao cadastro', async ({ page }) => {
    // Janela quase o dia todo: a indisponibilidade continua "próxima" (não terminou) em qualquer hora do teste.
    const id = Number(php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 00:30:00`, `${TODAY()} 23:58:00`, `E2E compromisso ${fx.u}`]));
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');

    // Lista com os dois botões; o lápis carrega a indisponibilidade no formulário.
    await page.locator(`#unavail-list [data-unavail-row="${id}"] .unavail-edit`).click();
    await expect(page.locator('#unavail-form-title')).toHaveText('Editando indisponibilidade');
    await expect(page.locator('#unavail-submit')).toContainText('Salvar alterações');
    await expect(page.locator('#unavail-cancel-edit')).toBeVisible();
    await expect(page.locator('#unavail-start-date')).toHaveValue(TODAY());
    await expect(page.locator('#unavail-start-time')).toHaveValue('00:30');
    await expect(page.locator('#unavail-end-time')).toHaveValue('23:58');
    await expect(page.locator('#unavail-reason')).toHaveValue(`E2E compromisso ${fx.u}`);
    await expect(page.locator('#unavail-allday')).not.toBeChecked();

    // Cancelar volta ao modo de cadastro, sem gravar nada.
    await page.locator('#unavail-cancel-edit').click();
    await expect(page.locator('#unavail-form-title')).toHaveText('Nova indisponibilidade');
    await expect(page.locator('#unavail-submit')).toContainText('Registrar indisponibilidade');
    await expect(page.locator('#unavail-cancel-edit')).toBeHidden();
    await expect(page.locator('#unavail-reason')).toHaveValue('');
    expect(rows()[0]).toMatchObject({ id, reason: `E2E compromisso ${fx.u}` });

    // Edita de verdade: novo horário e novo motivo; continua sendo o MESMO registro.
    await page.locator(`#unavail-list [data-unavail-row="${id}"] .unavail-edit`).click();
    await page.locator('#unavail-start-time').fill('01:00');
    await page.locator('#unavail-end-time').fill('23:30');
    await page.locator('#unavail-reason').fill(`E2E remarcado ${fx.u}`);
    await page.locator('#unavail-submit').click();
    await expect(page.locator('#unavail-list')).toContainText(`E2E remarcado ${fx.u}`);
    await expect(page.locator('#unavail-list')).toContainText('01:00–23:30');
    await expect(page.locator('#unavail-form-title')).toHaveText('Nova indisponibilidade');

    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({ id, user_id: fx.admin.id, all_day: 0, reason: `E2E remarcado ${fx.u}` });
    expect(saved[0].start_at).toBe(`${TODAY()} 01:00:00`);
    expect(saved[0].end_at).toBe(`${TODAY()} 23:30:00`);

    // Fechar recarrega e o mural mostra o horário novo.
    await page.locator('#unavailModal .btn-close').click();
    await expect(page.locator('#unavail-board .ub-reason')).toHaveText(`E2E remarcado ${fx.u}`);
  });

  test('editar: erro de validação não altera o registro; trocar para dia inteiro funciona', async ({ page }) => {
    const id = Number(php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 00:30:00`, `${TODAY()} 23:58:00`, `E2E editar ${fx.u}`]));
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');

    await page.locator(`#unavail-list [data-unavail-row="${id}"] .unavail-edit`).click();
    await page.locator('#unavail-end-time').fill('00:10');
    await page.locator('#unavail-submit').click();
    await expect(page.locator('#unavail-form-error')).toContainText('fim precisa ser depois do início');
    await expect(page.locator('#unavail-form-title')).toHaveText('Editando indisponibilidade');
    expect(rows()[0].end_at).toBe(`${TODAY()} 23:58:00`);

    // Marca "dia inteiro" e salva: vira 00:00–23:59:59.
    await page.locator('#unavail-allday').check();
    await expect(page.locator('#unavail-start-time')).toBeHidden();
    await page.locator('#unavail-submit').click();
    await expect(page.locator('#unavail-list')).toContainText('dia todo');
    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({ id, all_day: 1 });
    expect(saved[0].start_at).toBe(`${TODAY()} 00:00:00`);
    expect(saved[0].end_at).toBe(`${TODAY()} 23:59:59`);

    // Editar de novo um registro de dia inteiro: horas ficam vazias e escondidas.
    await page.locator(`#unavail-list [data-unavail-row="${id}"] .unavail-edit`).click();
    await expect(page.locator('#unavail-allday')).toBeChecked();
    await expect(page.locator('#unavail-start-time')).toBeHidden();
    await expect(page.locator('#unavail-start-time')).toHaveValue('');
  });

  test('editar pelo lápis do mural e pelo detalhe do calendário', async ({ page }) => {
    const id = Number(php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 00:30:00`, `${TODAY()} 23:58:00`, `E2E mural ${fx.u}`]));
    await login(page, fx.admin);
    await page.goto('/planning');

    // Mural: lápis abre o modal já em modo edição.
    await page.locator(`#unavail-board [data-unavail-id="${id}"] .ub-edit`).click();
    await waitModal(page, 'unavailModal');
    await expect(page.locator('#unavail-form-title')).toHaveText('Editando indisponibilidade');
    await expect(page.locator('#unavail-reason')).toHaveValue(`E2E mural ${fx.u}`);
    await expect(page.locator('#unavail-start-time')).toHaveValue('00:30');
    await page.locator('#unavail-reason').fill(`E2E pelo mural ${fx.u}`);
    await page.locator('#unavail-submit').click();
    await expect(page.locator('#unavail-list')).toContainText(`E2E pelo mural ${fx.u}`);
    expect(rows()[0].reason).toBe(`E2E pelo mural ${fx.u}`);
    await page.locator('#unavailModal .btn-close').click();
    await expect(page.locator('#unavail-board .ub-reason')).toHaveText(`E2E pelo mural ${fx.u}`);

    // Calendário: detalhe do bloco tem "Editar".
    await openCalendarDay(page);
    await page.locator('#calendar-container .tg-ev.ev-unavail').click();
    await waitModal(page, 'calInfoModal');
    await page.locator('#calInfoFooter').getByRole('button', { name: /Editar/ }).click();
    await waitModal(page, 'unavailModal');
    await expect(page.locator('#unavail-form-title')).toHaveText('Editando indisponibilidade');
    await expect(page.locator('#unavail-reason')).toHaveValue(`E2E pelo mural ${fx.u}`);
    await page.locator('#unavail-end-time').fill('23:30');
    await page.locator('#unavail-submit').click();
    await expect(page.locator('#unavail-list')).toContainText('00:30–23:30');
    expect(rows()[0].end_at).toBe(`${TODAY()} 23:30:00`);
  });

  test('editar: permissões (analista só edita a própria; super_admin edita qualquer uma e pode trocar a pessoa)', async ({ page, browser }) => {
    const adminRow = Number(php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 00:30:00`, `${TODAY()} 23:58:00`, `E2E do admin ${fx.u}`]));
    const analystRow = Number(php(['seed', JSON.stringify(fx), String(fx.analyst.id), `${TODAY()} 00:30:00`, `${TODAY()} 23:58:00`, `E2E do analista ${fx.u}`]));
    const form = (reason: string, extra: Record<string, string> = {}) => ({
      start_date: TODAY(), start_time: '14:00', end_time: '15:00', reason, ...extra,
    });

    const ctx = await browser.newContext({ timezoneId: 'America/Sao_Paulo', viewport: { width: 1366, height: 800 } });
    const ap = await ctx.newPage();
    await login(ap, fx.analyst);
    await ap.goto('/planning');
    const h = await csrfHeaders(ap);

    // Analista: não edita a do admin (403, nada muda); o mural dele não mostra lápis na do admin.
    const denied = await ap.request.post(`/planning/updateUnavailability/${adminRow}`, { headers: h, form: form('invadido') });
    expect(denied.status()).toBe(403);
    expect(rows().find(r => r.id === adminRow)!.reason).toBe(`E2E do admin ${fx.u}`);
    await expect(ap.locator(`#unavail-board [data-unavail-id="${adminRow}"] .ub-edit`)).toHaveCount(0);
    await expect(ap.locator(`#unavail-board [data-unavail-id="${analystRow}"] .ub-edit`)).toHaveCount(1);

    // Analista edita a própria; tentar passar user_id de outra pessoa não troca o dono.
    const own = await ap.request.post(`/planning/updateUnavailability/${analystRow}`, {
      headers: h, form: form(`E2E analista editou ${fx.u}`, { user_id: String(fx.admin.id) }),
    });
    expect(own.ok()).toBe(true);
    const ownRow = rows().find(r => r.id === analystRow)!;
    expect(ownRow.user_id).toBe(fx.analyst.id);
    expect(ownRow.reason).toBe(`E2E analista editou ${fx.u}`);
    expect(ownRow.start_at).toBe(`${TODAY()} 14:00:00`);

    // Validação também vale na edição; registro inexistente dá 404.
    const bad = await ap.request.post(`/planning/updateUnavailability/${analystRow}`, { headers: h, form: form('x', { end_time: '13:00' }) });
    expect(bad.status()).toBe(400);
    const none = await ap.request.post('/planning/updateUnavailability/999999999', { headers: h, form: form('x') });
    expect(none.status()).toBe(404);
    await ctx.close();

    // super_admin edita a do analista sem mexer no dono (sem user_id) ...
    await login(page, fx.admin);
    await page.goto('/planning');
    const ha = await csrfHeaders(page);
    const keep = await page.request.post(`/planning/updateUnavailability/${analystRow}`, { headers: ha, form: form(`E2E admin editou ${fx.u}`) });
    expect(keep.ok()).toBe(true);
    expect(rows().find(r => r.id === analystRow)!.user_id).toBe(fx.analyst.id);
    // ... e pode passar a indisponibilidade para outra pessoa.
    const move = await page.request.post(`/planning/updateUnavailability/${analystRow}`, { headers: ha, form: form(`E2E admin trocou ${fx.u}`, { user_id: String(fx.admin.id) }) });
    expect(move.ok()).toBe(true);
    expect(rows().find(r => r.id === analystRow)!.user_id).toBe(fx.admin.id);
  });

  test('repetir de segunda a sexta: grava a série, mural mostra "seg a sex" e a semana tem 5 blocos (sem sábado e domingo)', async ({ page }, testInfo) => {
    // Segunda-feira da semana atual (a semana do calendário vai de domingo a sábado).
    const mon = new Date(); mon.setDate(mon.getDate() - mon.getDay() + 1);
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');

    // Escolher a repetição esconde a data de fim e mostra "Repetir até".
    await expect(page.locator('#unavail-enddate-col')).toBeVisible();
    await expect(page.locator('#unavail-repeat-until-col')).toBeHidden();
    await page.locator('#unavail-repeat').selectOption('weekdays');
    await expect(page.locator('#unavail-enddate-col')).toBeHidden();
    await expect(page.locator('#unavail-repeat-until-col')).toBeVisible();
    await expect(page.locator('#unavail-repeat-days')).toBeHidden();
    await expect(page.locator('#unavail-start-label')).toHaveText('A partir de');

    await fillForm(page, { start: ymd(mon), startTime: '16:30', endTime: '17:30', reason: `E2E fisioterapia ${fx.u}` });
    await expect(page.locator('#unavail-list')).toContainText('seg a sex');
    await expect(page.locator('#unavail-list')).toContainText('16:30–17:30');
    await expect(page.locator('#unavail-list')).toContainText(`desde ${pad(mon.getDate())}/${pad(mon.getMonth() + 1)}/${mon.getFullYear()}`);

    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({ user_id: fx.admin.id, all_day: 0, repeat_days: '1,2,3,4,5', repeat_until: null });
    expect(saved[0].start_at).toBe(`${ymd(mon)} 16:30:00`);
    expect(saved[0].end_at).toBe(`${ymd(mon)} 17:30:00`);

    // Fechar recarrega: o mural mostra uma linha só, com "seg a sex".
    await page.locator('#unavailModal .btn-close').click();
    const board = page.locator('#unavail-board');
    await expect(board.locator('.ub-item')).toHaveCount(1);
    await expect(board.locator('.ub-rep')).toContainText('seg a sex');
    await expect(board.locator('.ub-range')).toHaveText('16:30–17:30');

    // Semana: 5 blocos, de segunda a sexta; domingo (1ª coluna) e sábado (7ª) vazios.
    await page.locator('#view-toggle [data-view="calendar"]').click();
    await page.locator('#cal-mode-toggle [data-mode="week"]').click();
    await expect(page.locator('#calendar-container .tg-wrap')).toBeVisible();
    const cols = page.locator('#calendar-container .tg-body .tg-col');
    await expect(cols).toHaveCount(7);
    await expect(page.locator('#calendar-container .tg-ev.ev-unavail')).toHaveCount(5);
    for (const i of [0, 6]) await expect(cols.nth(i).locator('.ev-unavail')).toHaveCount(0);
    for (const i of [1, 2, 3, 4, 5]) await expect(cols.nth(i).locator('.ev-unavail')).toHaveCount(1);
    await expect(cols.nth(3).locator('.ev-unavail')).toContainText('16:30–17:30');
    await page.screenshot({ path: testInfo.outputPath('indisponibilidade-semana-recorrente.png') });

    // Mês: aparece um chip por dia útil do mês a partir da data de início.
    await page.locator('#cal-mode-toggle [data-mode="month"]').click();
    await expect(page.locator('#calendar-container .cal-month-grid')).toBeVisible();
    await expect(page.locator('#calendar-container .cal-ext-unavail').first()).toBeVisible();
    await expect(page.locator('#calendar-container .cal-ext-unavail').first()).toContainText('16:30–17:30');
  });

  test('repetir em dias escolhidos com data final; sem escolher nenhum dia dá erro', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');

    await page.locator('#unavail-repeat').selectOption('custom');
    await expect(page.locator('#unavail-repeat-days')).toBeVisible();
    await fillForm(page, { startTime: '09:00', endTime: '10:00', reason: `E2E sem dia ${fx.u}` });
    await expect(page.locator('#unavail-form-error')).toContainText('ao menos um dia da semana');
    expect(rows()).toHaveLength(0);

    // Segunda, quarta e sexta até uma data futura.
    const until = new Date(); until.setDate(until.getDate() + 60);
    await fillForm(page, { days: [1, 3, 5], until: ymd(until) });
    await expect(page.locator('#unavail-list')).toContainText('seg, qua e sex');
    await expect(page.locator('#unavail-list')).toContainText(`até ${pad(until.getDate())}/${pad(until.getMonth() + 1)}/${until.getFullYear()}`);
    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({ repeat_days: '1,3,5', repeat_until: ymd(until) });

    // Data final antes do início: erro e nada muda.
    await page.locator('#unavail-list .unavail-edit').click();
    await expect(page.locator('#unavail-repeat')).toHaveValue('custom');
    await expect(page.locator('#unavail-day-1')).toBeChecked();
    await expect(page.locator('#unavail-day-2')).not.toBeChecked();
    await page.locator('#unavail-repeat-until').fill('2000-01-01');
    await page.locator('#unavail-submit').click();
    await expect(page.locator('#unavail-form-error')).toContainText('não pode terminar antes');
    expect(rows()[0].repeat_until).toBe(ymd(until));
  });

  test('editar a série (de seg a sex para só terça e quinta) e voltar para "não repete"; excluir avisa que vale para todas', async ({ page }) => {
    const mon = new Date(); mon.setDate(mon.getDate() - mon.getDay() + 1);
    const id = Number(php(['seed', JSON.stringify(fx), String(fx.admin.id), `${ymd(mon)} 16:30:00`, `${ymd(mon)} 17:30:00`, `E2E série ${fx.u}`, '1,2,3,4,5']));
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');

    // O formulário abre com a PRIMEIRA ocorrência e a repetição "segunda a sexta".
    await page.locator(`#unavail-list [data-unavail-row="${id}"] .unavail-edit`).click();
    await expect(page.locator('#unavail-repeat')).toHaveValue('weekdays');
    await expect(page.locator('#unavail-start-date')).toHaveValue(ymd(mon));
    await expect(page.locator('#unavail-start-time')).toHaveValue('16:30');
    await expect(page.locator('#unavail-end-time')).toHaveValue('17:30');
    await expect(page.locator('#unavail-enddate-col')).toBeHidden();

    // Escolher os dias mantém marcados os de "segunda a sexta"; deixa só terça e quinta.
    await page.locator('#unavail-repeat').selectOption('custom');
    await expect(page.locator('#unavail-day-1')).toBeChecked();
    for (const d of [1, 3, 5]) await page.locator(`#unavail-day-${d}`).uncheck();
    await page.locator('#unavail-submit').click();
    await expect(page.locator('#unavail-list')).toContainText('ter e qui');
    expect(rows()[0]).toMatchObject({ id, repeat_days: '2,4' });

    // Voltar para "não repete": limpa os campos e vira um evento único no primeiro dia.
    await page.locator(`#unavail-list [data-unavail-row="${id}"] .unavail-edit`).click();
    await expect(page.locator('#unavail-repeat')).toHaveValue('custom');
    await page.locator('#unavail-repeat').selectOption('');
    await expect(page.locator('#unavail-enddate-col')).toBeVisible();
    await expect(page.locator('#unavail-end-date')).toBeEnabled();
    await page.locator('#unavail-submit').click();
    await expect.poll(() => rows()[0].repeat_days).toBeNull();
    expect(rows()[0].repeat_until).toBeNull();
    await expect(page.locator('#unavail-list')).not.toContainText('ter e qui');

    // Excluir uma série: a confirmação avisa que vale para todas as ocorrências.
    await page.locator('#unavailModal .btn-close').click();   // recarrega a página
    await page.waitForURL(/view=kanban/);
    const id2 = Number(php(['seed', JSON.stringify(fx), String(fx.admin.id), `${ymd(mon)} 16:30:00`, `${ymd(mon)} 17:30:00`, `E2E série 2 ${fx.u}`, '1,2,3,4,5']));
    await page.goto('/planning');
    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');
    let message = '';
    page.once('dialog', d => { message = d.message(); d.accept(); });
    await page.locator(`#unavail-list [data-unavail-row="${id2}"] .unavail-del`).click();
    await expect.poll(() => rows().some(r => r.id === id2)).toBe(false);
    expect(message).toContain('Todas as ocorrências');
    expect(message).toContain('seg a sex');
  });

  test('detalhe do calendário de uma série mostra a ocorrência do dia e edita a série inteira', async ({ page }) => {
    // Série diária (todo dia): hoje sempre tem uma ocorrência, qualquer dia da semana.
    const start = new Date(); start.setDate(start.getDate() - 3);
    const id = Number(php(['seed', JSON.stringify(fx), String(fx.admin.id), `${ymd(start)} 16:30:00`, `${ymd(start)} 17:30:00`, `E2E diária ${fx.u}`, '1,2,3,4,5,6,7']));
    await login(page, fx.admin);
    await page.goto('/planning');
    await openCalendarDay(page);

    const block = page.locator('#calendar-container .tg-ev.ev-unavail');
    await expect(block).toHaveCount(1);
    await expect(block).toContainText('16:30–17:30');
    await block.click();
    await waitModal(page, 'calInfoModal');
    await expect(page.locator('#calInfoBody')).toContainText('todo dia');
    await expect(page.locator('#calInfoBody')).toContainText(`Ocorrência de ${pad(new Date().getDate())}/${pad(new Date().getMonth() + 1)}/${new Date().getFullYear()}`);
    await page.locator('#calInfoFooter').getByRole('button', { name: /Editar/ }).click();
    await waitModal(page, 'unavailModal');
    // O formulário traz a série (primeiro dia, 3 dias atrás), não o dia clicado.
    await expect(page.locator('#unavail-repeat')).toHaveValue('daily');
    await expect(page.locator('#unavail-start-date')).toHaveValue(ymd(start));
    await page.locator('#unavail-end-time').fill('18:00');
    await page.locator('#unavail-submit').click();
    await expect(page.locator('#unavail-list')).toContainText('16:30–18:00');
    expect(rows()[0]).toMatchObject({ id, repeat_days: '1,2,3,4,5,6,7' });
    expect(rows()[0].end_at).toBe(`${ymd(start)} 18:00:00`);
  });

  test('mural não aparece sem indisponibilidade e some ao excluir a última', async ({ page }) => {
    php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 00:00:00`, `${TODAY()} 23:59:00`, `E2E mural ${fx.u}`]);
    await login(page, fx.admin);
    await page.goto('/planning');
    await expect(page.locator('#unavail-board .ub-item')).toHaveCount(1);

    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');
    page.once('dialog', d => d.accept());
    await page.locator('#unavail-list .unavail-row .unavail-del').click();
    await expect(page.locator('#unavail-board')).toHaveCount(0);
    await expect(page.locator('#unavail-list')).toContainText('Nenhuma indisponibilidade');
    expect(rows()).toHaveLength(0);
  });
});

for (const width of [390, 320]) {
  test.describe(`celular ${width}px`, () => {
    test.use({ viewport: { width, height: 760 }, isMobile: true, hasTouch: true });

    test('botão "Indisponível", modal e mural cabem na tela', async ({ page }, testInfo) => {
      php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 00:00:00`, `${TODAY()} 23:59:00`, `E2E celular ${fx.u}`]);
      await login(page, fx.admin);
      await page.goto('/planning');
      await expect(page.locator('#pm')).toBeVisible();

      // Mural no topo, sem estourar a largura.
      const board = page.locator('#unavail-board');
      await expect(board).toBeVisible();
      await expect(board.locator('.ub-item')).toHaveCount(1);
      const over = await page.evaluate(() => ({ iw: window.innerWidth, doc: document.documentElement.scrollWidth }));
      expect(over.doc).toBeLessThanOrEqual(over.iw);
      await page.screenshot({ path: testInfo.outputPath(`unav-${width}-lista.png`) });

      // Botão na barra de ferramentas da lista, visível e sem apertar o contador de resultados.
      const btn = page.locator('#pm-btn-unav');
      await expect(btn).toBeVisible();
      const b = await btn.boundingBox();
      expect(b!.x + b!.width).toBeLessThanOrEqual(width);
      await btn.click();
      await waitModal(page, 'unavailModal');

      const dlg = await page.locator('#unavailModal .modal-content').boundingBox();
      expect(dlg!.x).toBeGreaterThanOrEqual(0);
      expect(dlg!.x + dlg!.width).toBeLessThanOrEqual(width);
      for (const sel of ['#unavail-start-date', '#unavail-start-time', '#unavail-end-date', '#unavail-end-time', '#unavail-reason', '#unavail-submit']) {
        const r = await page.locator(sel).boundingBox();
        expect(r!.x + r!.width, sel).toBeLessThanOrEqual(width);
      }
      await page.screenshot({ path: testInfo.outputPath(`unav-${width}-modal.png`) });

      // Registrar pelo celular.
      // Dia todo em horário: a lista só mostra o que ainda não terminou, então não depende da hora do teste.
      await fillForm(page, { startTime: '00:00', endTime: '23:59', reason: `E2E registrado no celular ${fx.u}` });
      await expect(page.locator('#unavail-list')).toContainText(`E2E registrado no celular ${fx.u}`);
      expect(rows()).toHaveLength(2);

      // Repetição: o seletor e os dias da semana cabem na tela.
      await page.locator('#unavail-repeat').selectOption('custom');
      const dayBox = await page.locator('#unavail-repeat-days').boundingBox();
      expect(dayBox!.x + dayBox!.width).toBeLessThanOrEqual(width);
      for (const d of [1, 7]) {
        const b = await page.locator(`label[for="unavail-day-${d}"]`).boundingBox();
        expect(b!.x + b!.width, `dia ${d}`).toBeLessThanOrEqual(width);
      }
      const rb = await page.locator('#unavail-repeat-until').boundingBox();
      expect(rb!.x + rb!.width).toBeLessThanOrEqual(width);
      await page.screenshot({ path: testInfo.outputPath(`unav-${width}-repetir.png`) });
      await page.locator('#unavail-repeat').selectOption('');

      // Botões de editar e excluir cabem na linha, e editar pelo celular funciona.
      const edit = page.locator('#unavail-list .unavail-edit').last();
      await expect(edit).toBeVisible();
      const eb = await edit.boundingBox();
      expect(eb!.x + eb!.width).toBeLessThanOrEqual(width);
      await edit.click();
      await expect(page.locator('#unavail-form-title')).toHaveText('Editando indisponibilidade');
      const sb = await page.locator('#unavail-cancel-edit').boundingBox();
      expect(sb!.x + sb!.width).toBeLessThanOrEqual(width);
      await page.screenshot({ path: testInfo.outputPath(`unav-${width}-editar.png`) });
      await page.locator('#unavail-reason').fill(`E2E editado no celular ${fx.u}`);
      await page.locator('#unavail-submit').click();
      await expect(page.locator('#unavail-list')).toContainText(`E2E editado no celular ${fx.u}`);
    });
  });
}
