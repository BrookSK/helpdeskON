import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: ajustes de Planejamento, Agenda, CRM e Dashboard Comercial.
 *  - Planejamento, visão Dia/Semana/Mês: cards e reunião no horário certo, sobreposição lado a lado,
 *    faixa "dia todo", clique em horário vazio, navegação de mês a partir do dia 31.
 *  - Reunião criada na Agenda aparece no Planejamento para responsável e participante (e só para eles).
 *  - Card criado por cliente em destaque no Dashboard e no Planejamento até ter responsável e data.
 *  - Google Agenda por usuário: botão só com a integração configurada; state inválido é recusado.
 *  - "Repetir" ao criar card (UI) e reunião (requisição do modal): quinzenal, com a série ligada.
 *  - Dashboard Comercial: e-mails da captação creditados à comercial, não ao dono da conta de envio.
 *  - CRM: editar nome/telefone/e-mail no card vale no contato e reativa a sequência parada por bounce.
 *  - Prospecção Automática: filtro de campanhas ativas/inativas/todas.
 *
 * O fixture neutraliza (e depois restaura) webhook, SMTP e Google do banco local.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/ajustes-fixture.php';

type U = { id: number; email: string; password: string; name: string };
type Fixture = {
  u: string; day: string; companyId: number;
  admin: U; narciso: U; outsider: U; evelyn: U; client: U;
  cards: { manha: number; sobreposto: number; prazo: number; diaTodo: number };
  clientCard: number; meetingId: number; campActive: number; campInactive: number;
  boardId: number; leadId: number; leadCardId: number; bouncedPart: number;
};

function php(args: string[]): string {
  return execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}

let fx: Fixture;
test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

async function login(page: Page, who: U) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(who.email);
  await page.locator('input[name="password"]').fill(who.password);
  await Promise.all([page.waitForURL(/dashboard/), page.locator('button[type="submit"]').click()]);
}

/** Calendário do Planejamento na visão Dia, no dia 'YYYY-MM-DD'. */
async function openDay(page: Page, ymd: string, query = '') {
  await page.goto('/planning?view=calendar' + query);
  await expect(page.locator('#calendar-container .cal-month-grid')).toBeVisible();
  await page.evaluate((d) => {
    const [y, m, dd] = d.split('-').map(Number);
    // @ts-ignore variáveis da página
    calDate = new Date(y, m - 1, dd);
    // @ts-ignore
    setCalMode('day');
  }, ymd);
  await expect(page.locator('#calendar-container .tg-wrap')).toBeVisible();
}

const adminFilter = () => `&assigned_to%5B%5D=${fx.admin.id}`;
/** Hoje no fuso do sistema (America/Sao_Paulo), 'YYYY-MM-DD'. */
const spToday = () => new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Sao_Paulo' }).format(new Date());
const px = (v: string) => parseFloat(v);

async function minHour(page: Page): Promise<number> {
  const first = await page.locator('.tg-hour-label').first().innerText();
  return parseInt(first.slice(0, 2), 10);
}

test.describe('Planejamento: visão Dia/Semana/Mês', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('Dia: cada item na posição do horário, sobreposição lado a lado e faixa "dia todo"', async ({ page }, testInfo) => {
    await login(page, fx.admin);
    await openDay(page, fx.day, adminFilter());
    const base = await minHour(page);

    // Reunião da Agenda às 14:00 (60 min), com os participantes
    const meeting = page.locator('.tg-ev.ev-meeting');
    await expect(meeting).toHaveCount(1);
    await expect(meeting).toContainText(`Alinhamento E2E ${fx.u}`);
    await expect(meeting).toContainText('14:00–15:00');
    await expect(meeting).toContainText('Narciso E2E');
    expect(px(await meeting.evaluate(e => (e as HTMLElement).style.top))).toBe((14 - base) * 48);
    expect(px(await meeting.evaluate(e => (e as HTMLElement).style.height))).toBe(48 - 2);

    // Desenvolvimento 09:00–11:00 (altura de 2 h) e o sobreposto 09:30–10:30 ficam lado a lado
    const manha = page.locator('.tg-ev', { hasText: `Dev manhã ${fx.u}` });
    const sobre = page.locator('.tg-ev', { hasText: `Sobreposto ${fx.u}` });
    expect(px(await manha.evaluate(e => (e as HTMLElement).style.top))).toBe((9 - base) * 48);
    expect(px(await manha.evaluate(e => (e as HTMLElement).style.height))).toBe(2 * 48 - 2);
    expect(px(await sobre.evaluate(e => (e as HTMLElement).style.top))).toBe((9.5 - base) * 48);
    const a = (await manha.boundingBox())!, b = (await sobre.boundingBox())!;
    expect(a.x + a.width).toBeLessThanOrEqual(b.x + 2);
    expect(Math.abs(a.width - b.width)).toBeLessThan(3);

    // Prazo às 18:00 vira marcador no horário
    const prazo = page.locator('.tg-ev.is-due', { hasText: `Prazo tarde ${fx.u}` });
    await expect(prazo).toContainText('Prazo ·');
    expect(px(await prazo.evaluate(e => (e as HTMLElement).style.top))).toBe((18 - base) * 48);

    // Card sem horário não some: vai para a faixa "dia todo"
    await expect(page.locator('.tg-allday-band')).toContainText(`Dia todo ${fx.u}`);
    await expect(page.locator('.tg-ev', { hasText: `Dia todo ${fx.u}` })).toHaveCount(0);
    await page.locator('#calendar-container').screenshot({ path: testInfo.outputPath('planning-dia.png') });
  });

  test('Dia: clicar num horário vazio abre o novo card com o prazo naquele horário', async ({ page }) => {
    await login(page, fx.admin);
    await openDay(page, fx.day, adminFilter());
    const base = await minHour(page);
    await page.evaluate(() => { const b = document.getElementById('tg-body'); if (b) b.scrollTop = 0; });
    await page.locator('.tg-col').first().click({ position: { x: 4, y: 30 } });
    await expect(page.locator('#createCardModal.show')).toBeVisible();
    await expect(page.locator('#createCardForm [name="due_date"]')).toHaveValue(`${fx.day}T${String(base).padStart(2, '0')}:30`);
  });

  test('Semana mostra a reunião e o cabeçalho do dia abre a visão Dia', async ({ page }) => {
    await login(page, fx.admin);
    await openDay(page, fx.day, adminFilter());
    await page.evaluate(() => { /* @ts-ignore */ setCalMode('week'); });
    await expect(page.locator('.tg-wrap.is-week')).toBeVisible();
    await expect(page.locator('.tg-ev.ev-meeting')).toHaveCount(1);
    const d = Number(fx.day.slice(8, 10));
    await page.locator('.tg-dayhead', { hasText: new RegExp(`\\b${d}/`) }).click();
    await expect(page.locator('.tg-wrap.is-week')).toHaveCount(0);
    await expect(page.locator('#cal-mode-toggle button[data-mode="day"]')).toHaveClass(/active/);
  });

  test('Mês mostra a reunião com horário; clicar abre os detalhes; o número do dia abre o dia', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning?view=calendar' + adminFilter());
    await expect(page.locator('#calendar-container .cal-month-grid')).toBeVisible();
    await page.evaluate((d) => {
      const [y, m, dd] = d.split('-').map(Number);
      // @ts-ignore
      calDate = new Date(y, m - 1, dd);
      // @ts-ignore
      setCalMode('month');
    }, fx.day);
    const chip = page.locator('.cal-ext-meeting', { hasText: `Alinhamento E2E ${fx.u}` });
    await expect(chip).toBeVisible();
    await expect(chip).toContainText('14:00');
    await chip.click();
    const modal = page.locator('#calInfoModal.show');
    await expect(modal).toBeVisible();
    await expect(modal).toContainText(`Alinhamento E2E ${fx.u}`);
    await expect(modal).toContainText('14:00–15:00');
    await expect(modal).toContainText('Participantes');
    await expect(modal).toContainText('Narciso E2E');
    await page.locator('#calInfoModal .btn-close').click();
    await expect(page.locator('#calInfoModal')).toBeHidden();

    const d = String(Number(fx.day.slice(8, 10)));
    const dayNum = page.locator('.cal-month-day-num:not(.other-month) .day-number', { hasText: new RegExp(`^${d}$`) }).first();
    await dayNum.click();
    await expect(page.locator('#cal-mode-toggle button[data-mode="day"]')).toHaveClass(/active/);
    await expect(page.locator('#calendar-container .tg-wrap')).toBeVisible();
  });

  test('navegar um mês a partir do dia 31 não pula o mês', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning?view=calendar' + adminFilter());
    await expect(page.locator('#calendar-container .cal-month-grid')).toBeVisible();
    await page.evaluate(() => { /* @ts-ignore */ calDate = new Date(2027, 0, 31); /* @ts-ignore */ setCalMode('month'); });
    await expect(page.locator('#cal-title')).toHaveText('Janeiro 2027');
    await page.locator('#cal-next').click();
    await expect(page.locator('#cal-title')).toHaveText('Fevereiro 2027');
    await page.locator('#cal-prev').click();
    await expect(page.locator('#cal-title')).toHaveText('Janeiro 2027');
  });
});

test.describe('Reuniões da Agenda no Planejamento', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('o participante vê a reunião no Dia e em "Suas próximas reuniões"', async ({ page }) => {
    await login(page, fx.narciso);
    await page.goto('/planning');
    const strip = page.locator('#upcoming-meetings');
    await expect(strip).toContainText(`Alinhamento E2E ${fx.u}`);
    await expect(strip).toContainText('Amanhã');
    await expect(strip).toContainText('14:00');

    await openDay(page, fx.day);
    await expect(page.locator('.tg-ev.ev-meeting', { hasText: `Alinhamento E2E ${fx.u}` })).toHaveCount(1);
    // Os cards do admin não aparecem para quem só vê os próprios
    await expect(page.locator('.tg-ev', { hasText: `Dev manhã ${fx.u}` })).toHaveCount(0);
  });

  test('quem não é responsável nem participante não vê a reunião', async ({ page }) => {
    await login(page, fx.outsider);
    await page.goto('/planning');
    await expect(page.locator('#upcoming-meetings')).toHaveCount(0);
    await openDay(page, fx.day);
    await expect(page.locator('.tg-ev.ev-meeting')).toHaveCount(0);
  });
});

test.describe('Cards criados por cliente', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('aparecem em destaque no Dashboard e no Planejamento até ter responsável e data', async ({ page }) => {
    await login(page, fx.admin);
    const item = () => page.locator('#pending-client-banner .pcb-item', { hasText: `Pedido do cliente ${fx.u}` });

    await page.goto('/dashboard');
    await expect(item()).toBeVisible();
    await expect(item()).toContainText('Sem responsável');
    await expect(item()).toContainText('Sem data');
    await expect(item()).toContainText(`Empresa E2E ${fx.u}`);
    await expect(item()).toContainText(`Cliente E2E ${fx.u}`);

    await page.goto('/planning');
    await expect(item()).toBeVisible();
    await item().getByRole('button', { name: 'Revisar' }).click();
    await expect(page.locator('#cardDetailModal.show')).toBeVisible();
  });

  test('o destaque ocupa pouco espaço: 3 itens e "Ver mais" para os demais', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning');
    const visible = page.locator('#pending-client-banner .pcb-item:visible');
    expect(await visible.count()).toBeLessThanOrEqual(3);
    const toggle = page.locator('#pcb-toggle');
    if (await toggle.count()) {
      const before = await visible.count();
      await toggle.click();
      expect(await page.locator('#pending-client-banner .pcb-item:visible').count()).toBeGreaterThan(before);
      await expect(toggle).toHaveText('Mostrar menos');
      await toggle.click();
      expect(await page.locator('#pending-client-banner .pcb-item:visible').count()).toBe(before);
    }
  });

  test('desenvolvedor também vê o destaque no Dashboard', async ({ page }) => {
    await login(page, fx.narciso);
    await expect(page.locator('#pending-client-banner .pcb-item', { hasText: `Pedido do cliente ${fx.u}` })).toBeVisible();
  });

  test('o cliente não vê o destaque', async ({ page }) => {
    await login(page, fx.client);
    await expect(page.locator('#pending-client-banner')).toHaveCount(0);
  });

  test('sai do destaque quando recebe responsável e data', async ({ page }) => {
    php(['triage', JSON.stringify(fx)]);
    await login(page, fx.admin);
    await page.goto('/dashboard');
    await expect(page.locator('.pcb-card-title', { hasText: `Pedido do cliente ${fx.u}` })).toHaveCount(0);
    await page.goto('/planning');
    await expect(page.locator('.pcb-card-title', { hasText: `Pedido do cliente ${fx.u}` })).toHaveCount(0);
  });
});

test.describe('Google Agenda por usuário', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('sem Client ID/Secret nenhum botão aparece (Planejamento e Agenda)', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning?view=calendar');
    await expect(page.locator('#google-connect')).toHaveCount(0);
    await expect(page.locator('a[href*="google/connect"]')).toHaveCount(0);
    await page.goto('/agenda');
    await expect(page.locator('#google-connect')).toHaveCount(0);
  });

  test('com a integração configurada aparece "Conectar Google Agenda" e o state é validado', async ({ page }) => {
    php(['google', JSON.stringify(fx), 'on']);
    try {
      await login(page, fx.admin);
      await page.goto('/planning?view=calendar');
      const btn = page.locator('#google-connect a', { hasText: 'Conectar Google Agenda' });
      await expect(btn).toBeVisible();
      await expect(btn).toHaveAttribute('href', /google\/connect\?return=planning/);
      await page.goto('/agenda');
      await expect(page.locator('#google-connect a', { hasText: 'Conectar Google Agenda' })).toBeVisible();

      // O fluxo vai ao Google com o escopo somente leitura e um state
      const go = await page.request.get('/google/connect?return=planning', { maxRedirects: 0 });
      expect(go.status()).toBe(302);
      const loc = go.headers()['location'];
      expect(loc).toContain('https://accounts.google.com/o/oauth2/v2/auth');
      expect(loc).toContain('calendar.readonly');
      expect(loc).toMatch(/state=[0-9a-f]{32}/);

      // Volta do Google com state errado: recusa e avisa
      await page.goto('/google/callback?code=qualquer&state=errado');
      await expect(page.locator('.alert-danger')).toContainText('Não foi possível validar a conexão com o Google');
    } finally {
      php(['google', JSON.stringify(fx), 'off']);
    }
  });
});

test.describe('Repetir', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('card do Planejamento: quinzenal 3 vezes cria a série', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.evaluate(() => { /* @ts-ignore */ openCreateModal(); });
    await expect(page.locator('#createCardModal.show')).toBeVisible();
    const title = `E2E Série card ${fx.u}`;
    await page.locator('#createCardForm [name="title"]').fill(title);
    await page.locator('#createCardForm [name="start_date"]').fill('2032-11-01T09:00');
    await page.locator('#createCardForm [name="due_date"]').fill('2032-11-03T18:00');
    await page.locator('#createCardForm select[name="repeat"]').selectOption('biweekly');
    await expect(page.locator('#createCardForm .rec-end')).toBeVisible();
    await page.locator('#createCardForm [name="repeat_count"]').fill('3');
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/planning/create') && r.status() === 200),
      page.locator('#createCardForm button[type="submit"]').click(),
    ]);
    await page.waitForLoadState('load');

    const rows = JSON.parse(php(['series', JSON.stringify(fx), title]));
    expect(rows.map((r: any) => r.start_date)).toEqual(['2032-11-01 09:00:00', '2032-11-15 09:00:00', '2032-11-29 09:00:00']);
    expect(rows.map((r: any) => r.due_date)).toEqual(['2032-11-03 18:00:00', '2032-11-17 18:00:00', '2032-12-01 18:00:00']);
    expect(new Set(rows.map((r: any) => r.recurrence_group)).size).toBe(1);
    expect(rows[0].recurrence_group).toBeTruthy();
  });

  test('card sem data não repete: o sistema pede a data', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/planning');
    await page.evaluate(() => { /* @ts-ignore */ openCreateModal(); });
    await expect(page.locator('#createCardModal.show')).toBeVisible();
    await page.locator('#createCardForm [name="title"]').fill(`E2E Sem data ${fx.u}`);
    await page.locator('#createCardForm select[name="repeat"]').selectOption('weekly');
    let msg = '';
    page.on('dialog', d => { msg = d.message(); d.dismiss(); });
    await page.locator('#createCardForm button[type="submit"]').click();
    await expect.poll(() => msg).toContain('Informe o início do desenvolvimento ou o prazo para repetir');
    expect(JSON.parse(php(['series', JSON.stringify(fx), `E2E Sem data ${fx.u}`]))).toHaveLength(0);
  });

  test('campos "Repetir" existem ao criar reunião e somem ao editar', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/agenda');
    await page.evaluate(() => { /* @ts-ignore */ openMeetingModal(); });
    await expect(page.locator('#mt-recurrence-wrap')).toBeVisible();
    await expect(page.locator('#mt-recurrence-wrap select[name="repeat"] option[value="biweekly"]')).toHaveCount(1);
    await page.locator('#mt-recurrence-wrap select[name="repeat"]').selectOption('custom');
    await expect(page.locator('#mt-recurrence-wrap .rec-custom')).toBeVisible();
    await page.keyboard.press('Escape');
    await page.evaluate((id) => { /* @ts-ignore */ openMeetingModal(id); }, fx.meetingId);
    await expect(page.locator('#mt-recurrence-wrap')).toBeHidden();
  });

  test('reunião: o que o modal envia cria a série quinzenal', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/agenda');
    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const title = `E2E Série reunião ${fx.u}`;
    const res = await page.request.post('/agenda/create', {
      headers: { 'X-CSRF-Token': token || '', 'X-Requested-With': 'XMLHttpRequest' },
      form: {
        meeting_type: 'operacional', title, meeting_at: '2032-12-01T14:00', assigned_to: String(fx.admin.id), status: 'agendada',
        repeat: 'biweekly', repeat_end: 'count', repeat_count: '3', repeat_interval: '1', repeat_unit: 'day', repeat_until: '',
      },
    });
    expect(res.status()).toBe(200);
    const body = await res.json();
    expect(body.recurrence_count).toBe(3);
    const rows = JSON.parse(php(['meetings', JSON.stringify(fx), title]));
    expect(rows.map((r: any) => r.meeting_at)).toEqual(['2032-12-01 14:00:00', '2032-12-15 14:00:00', '2032-12-29 14:00:00']);
    expect(new Set(rows.map((r: any) => r.recurrence_group)).size).toBe(1);
  });

  test('reunião sem horário não repete', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/agenda');
    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const res = await page.request.post('/agenda/create', {
      headers: { 'X-CSRF-Token': token || '', 'X-Requested-With': 'XMLHttpRequest' },
      form: { meeting_type: 'operacional', title: `E2E Sem horário ${fx.u}`, repeat: 'weekly', repeat_end: 'count', repeat_count: '3' },
    });
    expect(res.status()).toBe(400);
    expect((await res.json()).error).toContain('Informe a data e o horário');
  });
});

test.describe('Dashboard Comercial', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('e-mails da captação contam para a comercial e não para o dono da conta de envio', async ({ page }) => {
    await login(page, fx.admin);
    const today = spToday();
    await page.goto(`/agenda/dashboard?start=${today}&end=${today}`);
    const rows = page.locator('table tbody tr');
    const evelyn = rows.filter({ hasText: fx.evelyn.name });
    await expect(evelyn).toHaveCount(1);
    await expect(evelyn.locator('td').last()).toHaveText('3');
    await expect(rows.filter({ hasText: fx.admin.name })).toHaveCount(0);
    // Atalhos de período e rótulo do filtro
    await expect(page.locator('a', { hasText: 'Todo o período' })).toBeVisible();
    await expect(page.locator('select[name="user_id"] option', { hasText: 'Equipe comercial' })).toHaveCount(1);
    await expect(page.locator('#incEquipe')).not.toBeChecked();
  });

  test('administrador some do comparativo por padrão e entra quando escolhido no filtro', async ({ page }) => {
    await login(page, fx.admin);
    const today = spToday();
    await page.goto(`/agenda/dashboard?start=${today}&end=${today}&incluir_equipe=1`);
    await expect(page.locator('#incEquipe')).toBeChecked();
    await expect(page.locator('table tbody tr', { hasText: fx.evelyn.name })).toHaveCount(1);
    // Escolher a Evelyn no filtro mostra só ela
    await page.goto(`/agenda/dashboard?start=${today}&end=${today}&user_id=${fx.evelyn.id}`);
    await expect(page.locator('table tbody tr')).toHaveCount(1);
    await expect(page.locator('table tbody tr').first()).toContainText(fx.evelyn.name);
  });
});

test.describe('CRM: editar o contato pelo card', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('nome, telefone e e-mail valem no contato; e-mail devolvido é liberado e a sequência volta', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto(`/crm/board/${fx.boardId}`);
    await page.locator(`.crm-card[data-card-id="${fx.leadCardId}"]`).click();
    await expect(page.locator('#cardDetailModal.show')).toBeVisible();
    await expect(page.locator('#card-lead-email')).toHaveValue(`fulano@antigo${fx.u}.example.test`);

    const newEmail = `fulano@novo${fx.u}.example.test`;
    await page.locator('#card-title').fill(`Fulano Silva ${fx.u}`);
    await page.locator('#card-phone').fill('(11) 98888-7777');
    await page.locator('#card-lead-email').fill(newEmail);
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/crm/updateCard/') && r.status() === 200),
      page.locator('#cardDetailModal button[onclick="saveCardDetail()"]').click(),
    ]);
    await page.waitForLoadState('load');

    const r = JSON.parse(php(['contact', JSON.stringify(fx)]));
    expect(r.contact.lead_email).toBe(newEmail);
    expect(r.contact.contact_name).toBe(`Fulano Silva ${fx.u}`);
    expect(r.contact.phone).toBe('11988887777');
    expect(Number(r.contact.email_bounced)).toBe(0);
    expect(r.card.title).toBe(`Fulano Silva ${fx.u}`);
    expect(r.card.phone).toBe('11988887777');
    expect(r.participant.status).toBe('active');
    expect(r.participant.current_node).toBe('n2');

    // "Meus Leads" lê do mesmo contato
    const lead = await page.request.get(`/crm/leadDetail/${fx.leadId}`);
    const d = await lead.json();
    expect(d.contact.lead_email).toBe(newEmail);
    expect(d.contact.contact_name).toBe(`Fulano Silva ${fx.u}`);
  });

  test('e-mail inválido é recusado e nada é salvo', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto(`/crm/board/${fx.boardId}`);
    await page.locator(`.crm-card[data-card-id="${fx.leadCardId}"]`).click();
    await expect(page.locator('#cardDetailModal.show')).toBeVisible();
    await page.locator('#card-lead-email').fill('isso-nao-e-email');
    let msg = '';
    page.on('dialog', dlg => { msg = dlg.message(); dlg.dismiss(); });
    await page.locator('#cardDetailModal button[onclick="saveCardDetail()"]').click();
    await expect.poll(() => msg).toContain('E-mail inválido');
    const r = JSON.parse(php(['contact', JSON.stringify(fx)]));
    expect(r.contact.lead_email).toBe(`fulano@novo${fx.u}.example.test`);
  });
});

test.describe('Prospecção Automática: filtro de campanhas', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('Todas / Ativas / Inativas', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/crm/prospecting');
    const active = page.locator(`#tab-campaigns tr[data-id="${fx.campActive}"]`);
    const inactive = page.locator(`#tab-campaigns tr[data-id="${fx.campInactive}"]`);
    const filter = page.locator('#camp-status-filter');

    await filter.selectOption('all');
    await expect(active).toBeVisible();
    await expect(inactive).toBeVisible();

    await filter.selectOption('active');
    await expect(active).toBeVisible();
    await expect(inactive).toBeHidden();
    await expect(page.locator('#tab-campaigns tbody tr[data-status="inactive"]:visible')).toHaveCount(0);

    await filter.selectOption('inactive');
    await expect(inactive).toBeVisible();
    await expect(active).toBeHidden();
    await expect(page.locator('#tab-campaigns tbody tr[data-status="active"]:visible')).toHaveCount(0);

    // A escolha fica guardada ao recarregar
    await page.reload();
    await expect(filter).toHaveValue('inactive');
    await expect(active).toBeHidden();
    await filter.selectOption('all');
  });
});

for (const width of [390, 320]) {
  test.describe(`celular ${width}px`, () => {
    test.use({ viewport: { width, height: 800 } });

    const inside = async (page: Page, sel: string) => {
      const b = (await page.locator(sel).first().boundingBox())!;
      expect(b.x, sel).toBeGreaterThanOrEqual(0);
      expect(b.x + b.width, sel).toBeLessThanOrEqual(width + 1);
    };

    test('reuniões e destaque de clientes cabem na tela do Planejamento e do Dashboard', async ({ page }, testInfo) => {
      await login(page, fx.narciso);
      await page.goto('/planning');
      await expect(page.locator('#upcoming-meetings')).toBeVisible();
      await inside(page, '#upcoming-meetings');
      await inside(page, '#upcoming-meetings .um-item');
      await page.screenshot({ path: testInfo.outputPath(`planning-avisos-${width}.png`) });

      await page.goto('/dashboard');
      if (await page.locator('#pending-client-banner').count()) await inside(page, '#pending-client-banner');
      expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);
    });

    test('visão Dia do calendário cabe na tela e mostra a reunião', async ({ page }, testInfo) => {
      await login(page, fx.narciso);
      await openDay(page, fx.day);
      await expect(page.locator('.tg-ev.ev-meeting')).toHaveCount(1);
      await inside(page, '.tg-wrap');
      await inside(page, '.tg-ev.ev-meeting');
      await inside(page, '.tg-dayhead');
      expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);
      await page.locator('#calendar-container').screenshot({ path: testInfo.outputPath(`planning-dia-${width}.png`) });
    });
  });
}
