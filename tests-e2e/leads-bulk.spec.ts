import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: Meus Leads (filtros, seleção e ações em massa), resumo do andamento das sequências
 * e filtro por sequência no chat do WhatsApp.
 *
 * Leads do fixture (A..H): ver tests-e2e/leads-bulk-fixture.php. O comercial vê A, B, C, D e F
 * (F é de outra pessoa, mas foi inscrito por ele em sequência); G e H ele não vê.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/leads-bulk-fixture.php';

type U = { id: number; email: string; password: string; name: string };
type Fx = {
  u: string; me: U; admin: U; other: U; inst: number; board: number; cols: Record<string, number>;
  seq1: number; seq2: number; label: number; contacts: Record<string, number>; hasInstanceCol: boolean;
};
type State = Record<string, { column: string | null; outcome: string | null; labels: string[] }>;

function php(args: string[]): string {
  return execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}
const state = (): State => JSON.parse(php(['state', JSON.stringify(fx)]));

let fx: Fx;

test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.beforeEach(() => { php(['reset', JSON.stringify(fx)]); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

async function login(page: Page, user: U) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(user.email);
  await page.locator('input[name="password"]').fill(user.password);
  await Promise.all([page.waitForURL(u => !/login/.test(u.pathname)), page.locator('button[type="submit"]').click()]);
}

const rowIds = async (page: Page): Promise<string[]> => {
  const ids = await page.locator('tr[data-lead-id]').evaluateAll(els => els.map(e => (e as HTMLElement).dataset.leadId || ''));
  const byId: Record<string, string> = {};
  for (const [k, v] of Object.entries(fx.contacts)) byId[String(v)] = k;
  return ids.map(i => byId[i] || '?').sort();
};
const row = (page: Page, letter: string) => page.locator(`tr[data-lead-id="${fx.contacts[letter]}"]`);
const list = (page: Page, qs = '') => page.goto(`/crm/leads?q=${fx.u}${qs}`);
const csrf = async (page: Page) => ({ 'X-CSRF-Token': (await page.locator('meta[name="csrf-token"]').getAttribute('content')) || '', 'X-Requested-With': 'XMLHttpRequest' });

test.describe('desktop', () => {
  test.use({ viewport: { width: 1366, height: 850 } });

  test('lista do comercial: vê os dele e os que inscreveu; mostra WhatsApp, sequência e etapa', async ({ page }) => {
    await login(page, fx.me);
    await list(page);
    expect(await rowIds(page)).toEqual(['A', 'B', 'C', 'D', 'F']);
    await expect(page.locator('#leads-count')).toContainText('5');
    await expect(page.locator('#f-owner')).toHaveCount(0); // só quem vê todos escolhe responsável

    await expect(row(page, 'A').locator('.lead-wa')).toContainText('enviado');
    await expect(row(page, 'B').locator('.lead-wa')).toContainText('respondeu');
    await expect(row(page, 'F').locator('.lead-wa')).toContainText('não enviado');
    await expect(row(page, 'D').locator('.lead-wa')).toContainText('—');
    await expect(row(page, 'A').locator('.lead-seq')).toContainText(`E2E Seq Clínicas ${fx.u}`);
    await expect(row(page, 'A').locator('.lead-seq')).toContainText('ativo');
    await expect(row(page, 'B').locator('.lead-seq')).toContainText('finalizado');
    await expect(row(page, 'A').locator('.lead-stage')).toContainText('Novo');
    await expect(row(page, 'C').locator('.lead-labels')).toContainText(`E2E Etiqueta ${fx.u}`);
    await expect(row(page, 'D').locator('.lead-phone')).toContainText('sem telefone');
    await expect(row(page, 'C').locator('.lead-email')).toContainText(`c_${fx.u}@example.test`);
  });

  test('filtros: contato, WhatsApp, sequência, situação, etapa e etiqueta', async ({ page }) => {
    await login(page, fx.me);
    await list(page);

    // Pelo formulário: "Só e-mail"
    await page.locator('#f-channel').selectOption('email_only');
    await Promise.all([page.waitForURL(/channel=email_only/), page.getByRole('button', { name: 'Filtrar' }).click()]);
    expect(await rowIds(page)).toEqual(['C']);
    await expect(page.locator('#f-channel')).toHaveValue('email_only');

    const cases: [string, string[]][] = [
      ['&channel=phone', ['A', 'B', 'F']],
      ['&channel=no_phone', ['C', 'D']],
      ['&channel=both', ['A']],
      ['&channel=none', ['D']],
      ['&wa=sent', ['A', 'B']],
      ['&wa=not_sent', ['C', 'D', 'F']],
      ['&wa=replied', ['B']],
      [`&sequence=${fx.seq1}`, ['A', 'B']],
      [`&sequence=${fx.seq1}&seq_status=active`, ['A']],
      ['&sequence=any', ['A', 'B', 'C', 'F']],
      ['&sequence=none', ['D']],
      ['&seq_status=finished', ['B']],
      [`&column=${fx.cols.Novo}`, ['A']],
      ['&column=none', ['B', 'C', 'D', 'F']],
      [`&label=${fx.label}`, ['C']],
      ['&label=none', ['A', 'B', 'D', 'F']],
      ['&channel=phone&sequence=any&wa=not_sent', ['F']],
      ['&wa=skipped', ['F']],          // WhatsApp pulado por falta de telefone (F ganhou telefone depois)
      [`&sequence=${fx.seq2}&wa=skipped`, ['F']],
      ['&wa=failed', []],
    ];
    for (const [qs, expected] of cases) {
      await list(page, qs);
      expect(await rowIds(page), qs).toEqual(expected);
    }

    // O valor do filtro continua marcado e "Limpar" volta à lista completa
    await list(page, `&sequence=${fx.seq2}&wa=not_sent`);
    await expect(page.locator('#f-sequence')).toHaveValue(String(fx.seq2));
    await expect(page.locator('#f-wa')).toHaveValue('not_sent');
    await page.locator('#btn-clear-filters').click();
    await expect(page.locator('#f-sequence')).toHaveValue('');

    // Filtro sem resultado
    await list(page, '&channel=email_only&wa=sent');
    await expect(page.locator('#leads-table')).toHaveCount(0);
    await expect(page.getByText('Nenhum lead encontrado.')).toBeVisible();
  });

  test('super_admin vê todos os leads e filtra por responsável', async ({ page }) => {
    await login(page, fx.admin);
    await list(page);
    expect(await rowIds(page)).toEqual(['A', 'B', 'C', 'D', 'F', 'G', 'H']);
    await expect(page.locator('#f-owner')).toBeVisible();
    await list(page, '&owner=none');
    expect(await rowIds(page)).toEqual(['H']);
    await list(page, `&owner=${fx.other.id}`);
    expect(await rowIds(page)).toEqual(['F', 'G']);
  });

  test('descadastrado sai de Ativos (e da contagem) e aparece na aba Descadastrados', async ({ page }) => {
    php(['unsub', JSON.stringify(fx), 'B', '1']);
    await login(page, fx.me);
    await list(page);
    expect(await rowIds(page)).toEqual(['A', 'C', 'D', 'F']);
    await expect(page.locator('#leads-count')).toContainText('4');
    await expect(page.locator('#tab-active')).toHaveClass(/active/);

    // Pela aba (mesmo caminho do usuário), mantendo a busca
    await Promise.all([page.waitForURL(/unsubscribed=1/), page.locator('#tab-unsubscribed').click()]);
    await expect(page.locator('#tab-unsubscribed')).toHaveClass(/active/);
    expect(await rowIds(page)).toEqual(['B']);
    await expect(page.locator('#leads-count')).toContainText('1');

    // Filtrar dentro da aba continua nela
    await page.locator('#f-channel').selectOption('phone');
    await Promise.all([page.waitForURL(/channel=phone/), page.getByRole('button', { name: 'Filtrar' }).click()]);
    expect(page.url()).toContain('unsubscribed=1');
    expect(await rowIds(page)).toEqual(['B']);
    await expect(page.locator('#btn-clear-filters')).toHaveAttribute('href', /unsubscribed=1$/);

    // Ação em massa na aba vale para o descadastrado
    page.on('dialog', d => { void d.accept(); });
    await row(page, 'B').locator('.lead-sel').check();
    await page.locator('#bulk-stage').selectOption(String(fx.cols.Contatado));
    await page.locator('#bulk-stage-go').click();
    await expect(page.locator('#bulk-msg')).toContainText('movido');
    expect(state().B.column).toBe('Contatado');

    // Reativado volta para Ativos
    php(['unsub', JSON.stringify(fx), 'B', '0']);
    await list(page);
    expect(await rowIds(page)).toEqual(['A', 'B', 'C', 'D', 'F']);
  });

  test('filtro "Saiu da sequência por: pediu para sair": ação em massa vale para ativos e descadastrados', async ({ page }) => {
    for (const k of ['A', 'B']) php(['stop', JSON.stringify(fx), k, 'unsubscribed']);
    php(['unsub', JSON.stringify(fx), 'B', '1']);
    try {
      await login(page, fx.me);
      await list(page, '&stop=unsubscribed');
      expect(await rowIds(page)).toEqual(['A', 'B']);
      page.on('dialog', d => { void d.accept(); });
      await page.locator('#sel-page').check();
      await expect(page.locator('#bulk-count')).toHaveText('2 selecionado(s)');
      await page.locator('#bulk-stage').selectOption(String(fx.cols.Contatado));
      await page.locator('#bulk-stage-go').click();
      await expect(page.locator('#bulk-msg')).toContainText('movido');
      expect(state().A.column).toBe('Contatado');
      expect(state().B.column).toBe('Contatado');
    } finally {
      for (const k of ['A', 'B']) php(['stop', JSON.stringify(fx), k, '-']);
      php(['unsub', JSON.stringify(fx), 'B', '0']);
    }
  });

  test('ação em massa: marcar leads, mudar de etapa no CRM e conferir o resultado', async ({ page }) => {
    await login(page, fx.me);
    await list(page);
    await expect(page.locator('#bulk-bar')).toBeHidden();

    await row(page, 'A').locator('.lead-sel').check();
    await row(page, 'B').locator('.lead-sel').check();
    await expect(page.locator('#bulk-bar')).toBeVisible();
    await expect(page.locator('#bulk-count')).toHaveText('2 selecionado(s)');

    // Sem escolher a etapa, avisa e não faz nada
    await page.locator('#bulk-stage-go').click();
    await expect(page.locator('#bulk-msg')).toContainText('Escolha a etapa');

    const dialogs: string[] = [];
    page.on('dialog', d => { dialogs.push(d.message()); void d.accept(); });
    await page.locator('#bulk-stage').selectOption(String(fx.cols.Contatado));
    await page.locator('#bulk-stage-go').click();
    await expect(page.locator('#bulk-msg')).toContainText('movido');
    await page.waitForLoadState('load');
    await expect(row(page, 'A').locator('.lead-stage')).toContainText('Contatado');
    await expect(row(page, 'B').locator('.lead-stage')).toContainText('Contatado');
    expect(dialogs.join('\n')).toContain('Mover 2 lead(s)');

    const s = state();
    expect(s.A.column).toBe('Contatado'); // já tinha card: foi movido
    expect(s.B.column).toBe('Contatado'); // não tinha: ganhou card na etapa
    expect(s.C.column).toBeNull();        // não marcado: intocado
    expect(s.D.column).toBeNull();

    // O filtro por etapa já enxerga o resultado
    await list(page, `&column=${fx.cols.Contatado}`);
    expect(await rowIds(page)).toEqual(['A', 'B']);
  });

  test('ação em massa: etiqueta nova em vários leads, filtrar por ela e remover', async ({ page }) => {
    await login(page, fx.me);
    await list(page);
    const dialogs: string[] = [];
    page.on('dialog', d => { dialogs.push(d.message()); void d.accept(); });

    // Marca pela caixa "todos desta página"
    await page.locator('#sel-page').check();
    await expect(page.locator('#bulk-count')).toHaveText('5 selecionado(s)');
    await page.locator('#sel-page').uncheck();
    await expect(page.locator('#bulk-bar')).toBeHidden();

    for (const k of ['A', 'B', 'D']) await row(page, k).locator('.lead-sel').check();
    const nome = `prospecção whatsapp ${fx.u}`;
    await page.locator('#bulk-label').selectOption('__new__');
    await expect(page.locator('#bulk-label-new')).toBeVisible();
    await page.locator('#bulk-label-add').click(); // sem nome
    await expect(page.locator('#bulk-msg')).toContainText('Digite o nome');
    await page.locator('#bulk-label-new').fill(nome);
    await page.locator('#bulk-label-add').click();
    await expect(page.locator('#bulk-msg')).toContainText('3 lead(s) recebeu(ram) a etiqueta');
    await page.waitForLoadState('load');
    await expect(row(page, 'A').locator('.lead-labels')).toContainText(nome);
    expect(dialogs.join('\n')).toContain(`Adicionar a etiqueta "${nome}" a 3 lead(s)?`);

    let s = state();
    for (const k of ['A', 'B', 'D']) expect(s[k].labels, k).toContain(nome);
    expect(s.C.labels).toEqual([`E2E Etiqueta ${fx.u}`]);

    // Filtra pela etiqueta nova
    const opt = page.locator('#f-label option', { hasText: nome });
    const labelId = await opt.getAttribute('value');
    await list(page, `&label=${labelId}`);
    expect(await rowIds(page)).toEqual(['A', 'B', 'D']);

    // Remove de A e B
    await row(page, 'A').locator('.lead-sel').check();
    await row(page, 'B').locator('.lead-sel').check();
    await page.locator('#bulk-label').selectOption(String(labelId));
    await page.locator('#bulk-label-remove').click();
    await expect(page.locator('#bulk-msg')).toContainText('2 lead(s) perdeu(ram) a etiqueta');
    await page.waitForLoadState('load');
    s = state();
    expect(s.A.labels).not.toContain(nome);
    expect(s.B.labels).not.toContain(nome);
    expect(s.D.labels).toContain(nome);
  });

  test('ação em massa pela API: todos do filtro, escopo do comercial e etapa de fechamento', async ({ page }) => {
    await login(page, fx.me);
    await list(page);
    const headers = await csrf(page);

    // "Todos do filtro": sequência 1 = A e B
    const all = await page.request.post('/crm/bulkLeads', {
      headers, form: { action: 'add_label', label_id: String(fx.label), all_filtered: '1', sequence: String(fx.seq1) },
    });
    expect(all.ok()).toBe(true);
    const j = await all.json();
    expect(j).toMatchObject({ success: true, total: 2, changed: 2 });
    let s = state();
    expect(s.A.labels).toContain(`E2E Etiqueta ${fx.u}`);
    expect(s.B.labels).toContain(`E2E Etiqueta ${fx.u}`);
    expect(s.F.labels).toEqual([]);

    // Lead de outra pessoa (G) e sem dono (H) ficam de fora
    const out = await page.request.post('/crm/bulkLeads', { headers, form: { action: 'add_label', label_id: String(fx.label), 'ids[]': [String(fx.contacts.G), String(fx.contacts.H)] } });
    expect(out.status()).toBe(422);
    expect((await out.json()).error).toBe('Nenhum lead selecionado.');
    s = state();
    expect(s.G.labels).toEqual([]);
    expect(s.H.labels).toEqual([]);

    // Etapa de fechamento exige quem fechou: recusa e não muda nada
    const closed = await page.request.post('/crm/bulkLeads', { headers, form: { action: 'move_stage', column_id: String(fx.cols.Fechado), 'ids[]': String(fx.contacts.A) } });
    expect(closed.status()).toBe(422);
    expect((await closed.json()).error).toContain('quem fechou');
    expect(state().A.column).toBe('Novo');

    // Ação inválida e etapa vazia
    expect((await page.request.post('/crm/bulkLeads', { headers, form: { action: 'apagar', 'ids[]': String(fx.contacts.A) } })).status()).toBe(422);
    expect((await page.request.post('/crm/bulkLeads', { headers, form: { action: 'move_stage', 'ids[]': String(fx.contacts.A) } })).status()).toBe(422);
  });

  test('sequências: cartão em português simples e "Acompanhar estado" explica cada grupo', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/sequences');
    const c1 = page.locator(`.seq-card-stats[data-seq-id="${fx.seq1}"]`);
    await expect(c1).toContainText('2 já receberam o WhatsApp');
    await expect(c1).not.toContainText('esperando a vez');
    await expect(c1.locator('.seq-chat-line')).toContainText('2 de 2 já aparecem como conversa no WhatsApp');
    await expect(c1.locator('.seq-chat-line')).toContainText('1 responderam');
    await expect(c1.locator('.seq-window-line')).toContainText('seg a sex, 09:00 às 18:00');
    await expect(c1.locator('.seq-window-line')).toContainText('máx. 80/dia');

    const c2 = page.locator(`.seq-card-stats[data-seq-id="${fx.seq2}"]`);
    await expect(c2).toContainText('0 já receberam o WhatsApp · 1 ganharam telefone depois · 1 sem telefone');
    await expect(c2.locator('.seq-chat-line')).toContainText('0 de 2 já aparecem como conversa no WhatsApp');
    // Legenda: cada número explicado
    await c2.locator('.seq-legend summary').click();
    await expect(c2.locator('.seq-legend')).toContainText('ganharam telefone depois');
    await expect(c2.locator('.seq-legend')).toContainText('o WhatsApp foi pulado');
    await expect(c2.locator('.seq-legend')).toContainText('Não há número para enviar');

    // Atalhos para os leads e para o chat
    const card2 = page.locator('.card', { has: c2 });
    await expect(card2.locator('.seq-leads-link')).toHaveAttribute('href', new RegExp(`crm/leads\\?sequence=${fx.seq2}$`));
    await expect(card2.locator('.seq-chat-link')).toHaveAttribute('href', new RegExp(`whatsapp/chat\\?sequence=${fx.seq2}$`));

    // Acompanhar estado da sequência 1: tudo foi enviado
    await page.locator('.card', { has: c1 }).getByRole('button', { name: /Acompanhar estado/ }).click();
    const health = page.locator('#prog-health');
    await expect(health).toBeVisible();
    await expect(health.locator('#prog-health-title')).toContainText('Situação dos 2 leads');
    await expect(health.locator('[data-group="sent"]')).toContainText('Já receberam o WhatsApp');
    await expect(health.locator('[data-group="sent"]')).toContainText('2');
    await expect(health).toContainText('Quando envia: seg a sex, 09:00 às 18:00');
    // Com a conexão da sequência (migration 138) a conexão aparece e, estando "open", sem aviso de queda
    if (fx.hasInstanceCol) await expect(health).toContainText('E2E Conexão');
    await expect(health).not.toContainText('desconectada');
    await expect(health).not.toContainText('esperando a vez');
  });

  test('sequências: quem ganhou telefone depois pode ser refeito, e motivos de falta de telefone são explicados', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto('/sequences');
    const c2 = page.locator(`.seq-card-stats[data-seq-id="${fx.seq2}"]`);
    await page.locator('.card', { has: c2 }).getByRole('button', { name: /Acompanhar estado/ }).click();
    const health = page.locator('#prog-health');
    await expect(health.locator('[data-group="phone_late"]')).toContainText('Ganharam telefone depois');
    await expect(health.locator('[data-group="phone_late"]')).toContainText(`E2E F ${fx.u}`);
    await expect(health.locator('[data-group="no_phone"]')).toContainText('Sem telefone');
    await expect(health.locator('[data-group="no_phone"] a')).toHaveAttribute('href', new RegExp(`crm/leads\\?sequence=${fx.seq2}&wa=skipped$`));
    await expect(health.locator('#prog-nophone')).toContainText('Ainda sem telefone');
    await expect(health.locator('#prog-nophone')).toContainText('Como resolver');

    const part = JSON.parse(php(['part', JSON.stringify(fx), 'F', '2']));
    expect(part).toMatchObject({ status: 'active', requeued: 0 });

    const dialogs: string[] = [];
    page.on('dialog', d => { dialogs.push(d.message()); void d.accept(); });
    const btn = health.locator('.seq-action[data-scope="phone_late"]');
    await expect(btn).toContainText('Enviar o WhatsApp para quem ganhou telefone depois (1)');
    await btn.click();
    await expect(page.locator('#prog-action-msg')).toContainText('1 lead(s) voltaram para a fila');
    expect(dialogs.join('\n')).toContain('Enviar o WhatsApp para 1 lead(s) que ganharam telefone depois?');

    const after = JSON.parse(php(['part', JSON.stringify(fx), 'F', '2']));
    expect(after).toMatchObject({ status: 'active', current_node: 'w', requeued: 1 });
    // O painel atualiza: F saiu de "ganharam telefone depois" e entrou na fila
    await expect(health.locator('[data-group="phone_late"]')).toHaveCount(0);
    await expect(health.locator('[data-group="queued"]')).toContainText('Na fila para enviar');
    await expect(health.locator('.seq-action')).toHaveCount(0);

    // Sem nada para refazer, a API recusa
    const headers = { 'X-CSRF-Token': (await page.locator('meta[name="csrf-token"]').getAttribute('content')) || '', 'X-Requested-With': 'XMLHttpRequest' };
    const again = await page.request.post(`/sequences/requeue/${fx.seq2}`, { headers, form: { scope: 'phone_late' } });
    expect(again.status()).toBe(422);
    expect((await again.json()).error).toBe('Nenhum lead para refazer agora.');
    const bad = await page.request.post(`/sequences/requeue/${fx.seq2}`, { headers, form: { scope: 'tudo' } });
    expect(bad.status()).toBe(422);
  });

  test('chat: filtro por sequência mostra só os leads dela e explica quantos já são conversa', async ({ page }) => {
    await login(page, fx.admin);
    await page.goto(`/whatsapp/chat?sequence=${fx.seq1}`);
    await expect(page.locator('#filter-sequence')).toHaveValue(String(fx.seq1));
    await expect(page.locator('#filter-assigned')).toHaveValue('all');
    await expect(page.locator('#seq-filter-info')).toContainText('2 de 2 lead(s) da sequência já têm conversa aqui');
    await expect(page.locator(`.wpp-contact-item[data-id="${fx.contacts.A}"]`)).toBeVisible();
    await expect(page.locator(`.wpp-contact-item[data-id="${fx.contacts.B}"]`)).toBeVisible();
    await expect(page.locator(`.wpp-contact-item[data-id="${fx.contacts.H}"]`)).toHaveCount(0);

    // Sequência 2: ninguém recebeu WhatsApp ainda, então não há conversa
    await page.locator('#filter-sequence').selectOption(String(fx.seq2));
    await expect(page.locator('#seq-filter-info')).toContainText('0 de 2 lead(s) da sequência já têm conversa aqui');
    await expect(page.locator('#seq-filter-info')).toContainText('2 ainda não receberam WhatsApp');
    await expect(page.locator('.wpp-contact-item')).toHaveCount(0);

    // Sem filtro volta a lista
    await page.locator('#filter-sequence').selectOption('');
    await expect(page.locator('#seq-filter-info')).toBeHidden();
  });
});

for (const width of [390, 320]) {
  test.describe(`celular ${width}px`, () => {
    test.use({ viewport: { width, height: 800 }, isMobile: true, hasTouch: true });

    test('Meus Leads: filtros, seleção e barra de ações cabem na tela', async ({ page }, testInfo) => {
      await login(page, fx.me);
      await list(page);
      const over = await page.evaluate(() => ({ iw: window.innerWidth, doc: document.documentElement.scrollWidth }));
      expect(over.doc).toBeLessThanOrEqual(over.iw);
      for (const sel of ['#f-channel', '#f-wa', '#f-sequence', '#f-seq-status', '#f-column', '#f-label']) {
        const b = await page.locator(sel).boundingBox();
        expect(b!.x, sel).toBeGreaterThanOrEqual(0);
        expect(b!.x + b!.width, sel).toBeLessThanOrEqual(width);
      }
      await page.screenshot({ path: testInfo.outputPath(`leads-${width}-lista.png`), fullPage: false });

      await row(page, 'A').locator('.lead-sel').scrollIntoViewIfNeeded();
      await row(page, 'A').locator('.lead-sel').check();
      await row(page, 'B').locator('.lead-sel').check();
      const bar = page.locator('#bulk-bar');
      await expect(bar).toBeVisible();
      const bb = await bar.boundingBox();
      expect(bb!.x).toBeGreaterThanOrEqual(0);
      expect(bb!.x + bb!.width).toBeLessThanOrEqual(width);
      for (const sel of ['#bulk-stage', '#bulk-stage-go', '#bulk-label', '#bulk-label-add', '#bulk-label-remove']) {
        const b = await page.locator(sel).boundingBox();
        expect(b!.x, sel).toBeGreaterThanOrEqual(0);
        expect(b!.x + b!.width, sel).toBeLessThanOrEqual(width);
      }
      await page.screenshot({ path: testInfo.outputPath(`leads-${width}-acoes.png`) });
    });

    test('Sequências: cartão com o andamento cabe na tela', async ({ page }, testInfo) => {
      await login(page, fx.admin);
      await page.goto('/sequences');
      const c1 = page.locator(`.seq-card-stats[data-seq-id="${fx.seq1}"]`);
      await expect(c1).toBeVisible();
      const b = await page.locator('.card', { has: c1 }).boundingBox();
      expect(b!.x).toBeGreaterThanOrEqual(0);
      expect(b!.x + b!.width).toBeLessThanOrEqual(width);
      const over = await page.evaluate(() => ({ iw: window.innerWidth, doc: document.documentElement.scrollWidth }));
      expect(over.doc).toBeLessThanOrEqual(over.iw);
      await page.screenshot({ path: testInfo.outputPath(`seq-${width}-cartao.png`) });
    });
  });
}
