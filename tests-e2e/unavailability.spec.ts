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
type Row = { id: number; user_id: number; all_day: number; start_at: string; end_at: string; reason: string | null };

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
async function fillForm(page: Page, f: { start?: string; startTime?: string; end?: string; endTime?: string; allDay?: boolean; reason?: string }) {
  if (f.allDay) await page.locator('#unavail-allday').check();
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
    await fillForm(page, { startTime: '10:00', endTime: '11:00', reason: `E2E para o analista ${fx.u}` });
    await expect(page.locator('#unavail-list')).toContainText(fx.analyst.name);
    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0].user_id).toBe(fx.analyst.id);
  });

  test('mural não aparece sem indisponibilidade e some ao excluir a última', async ({ page }) => {
    php(['seed', JSON.stringify(fx), String(fx.admin.id), `${TODAY()} 00:00:00`, `${TODAY()} 23:59:00`, `E2E mural ${fx.u}`]);
    await login(page, fx.admin);
    await page.goto('/planning');
    await expect(page.locator('#unavail-board .ub-item')).toHaveCount(1);

    await page.locator('#btn-unavail').click();
    await waitModal(page, 'unavailModal');
    page.once('dialog', d => d.accept());
    await page.locator('#unavail-list .unavail-row button').click();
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
      await fillForm(page, { startTime: '10:00', endTime: '11:00', reason: `E2E registrado no celular ${fx.u}` });
      await expect(page.locator('#unavail-list')).toContainText(`E2E registrado no celular ${fx.u}`);
      expect(rows()).toHaveLength(2);
    });
  });
}
