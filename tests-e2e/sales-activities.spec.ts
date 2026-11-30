import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: pedidos da Evelyn (comercial).
 * - CRM → "Atividades do dia": lista o que está marcado (atrasadas, de hoje,
 *   concluídas, reuniões da Agenda), com contador no menu. O lead que responde
 *   o WhatsApp da sequência vira a atividade "Responder o cliente" sozinho.
 * - Nova atividade (com lead), concluir, reabrir, excluir, navegar entre dias.
 * - Sequência: opção "criar atividade quando o lead responder" vai no salvar.
 * - Caixa de Entrada: quantos e-mails ainda saem até o fim do dia pela conta.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/sales-activities-fixture.php';

type Fixture = {
  u: string; leadId: number; leadName: string; seqWa: number; seqEmail: number; accountId: number;
  admin: { id: number; email: string; password: string };
};
function php(args: string[]): string {
  return execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}

let fx: Fixture;
test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

const activities = () => JSON.parse(php(['activities', JSON.stringify(fx)])) as any[];

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.admin.email);
  await page.locator('input[name="password"]').fill(fx.admin.password);
  await Promise.all([page.waitForURL(/dashboard/), page.locator('button[type="submit"]').click()]);
}

async function waitModal(page: Page, id: string) {
  await expect(page.locator(`#${id}.show`)).toBeVisible();
  await expect.poll(() => page.locator(`#${id}`).evaluate(el => {
    const dialog = el.querySelector('.modal-dialog') as HTMLElement;
    return getComputedStyle(el).opacity === '1' && getComputedStyle(dialog).transform === 'none';
  })).toBe(true);
}

const item = (page: Page, text: string) => page.locator('.act-item', { hasText: text });

test.describe('desktop', () => {
  test.use({ viewport: { width: 1366, height: 860 } });

  test('lead respondeu o WhatsApp: atividade "Responder" aparece em Atividades do dia', async ({ page }, testInfo) => {
    // A atividade foi criada pelo motor da sequência na resposta do lead
    const reply = activities().find(a => a.source === 'sequence_reply');
    expect(reply).toBeTruthy();
    expect(reply.title).toBe(`Responder ${fx.leadName} (WhatsApp)`);
    expect(+reply.assigned_to).toBe(fx.admin.id);

    await login(page);
    await page.goto('/dashboard');
    // Com o menu do CRM fechado, o contador aparece no próprio "CRM"
    await expect(page.locator('#nav-crm-activities-badge')).toHaveText('2'); // resposta de hoje + ligação atrasada
    await page.locator('.crm-caret').click();
    const nav = page.locator('#nav-activities');
    await expect(nav).toBeVisible();
    await expect(nav).toContainText('Atividades do dia');
    await expect(nav.locator('.badge')).toHaveText('2');
    await nav.click();
    await expect(page).toHaveURL(/\/activities/);

    const today = page.locator('#act-group-today');
    const card = today.locator('.act-item', { hasText: `Responder ${fx.leadName}` });
    await expect(card).toBeVisible();
    await expect(card).toContainText('automática');
    await expect(card).toContainText(`Tenho interesse, pode me ligar? ${fx.u}`);
    await expect(card.getByRole('link', { name: /Abrir conversa/ })).toHaveAttribute('href', new RegExp(`whatsapp/chat/${fx.leadId}$`));

    const overdue = page.locator('#act-group-overdue');
    await expect(overdue.locator('.act-item', { hasText: `Ligar para confirmar proposta ${fx.u}` })).toBeVisible();
    await expect(page.locator('#act-summary [data-count="overdue"]')).toContainText('1 atrasada');
    await expect(page.locator('#act-meetings')).toContainText(`Reunião E2E ${fx.u}`);
    await expect(page.locator('#act-meetings')).toContainText('15:00');
    await page.screenshot({ path: testInfo.outputPath('atividades-do-dia.png'), fullPage: true });
  });

  test('concluir, reabrir e excluir', async ({ page }) => {
    await login(page);
    await page.goto('/activities');
    const title = `Responder ${fx.leadName}`;
    await item(page, title).getByRole('button', { name: 'Concluir' }).click();
    await expect(page.locator('#act-group-done .act-item', { hasText: title })).toBeVisible();
    expect(activities().find(a => a.source === 'sequence_reply').status).toBe('done');
    await expect(page.locator('#nav-activities .badge')).toHaveText('1');

    await page.locator('#act-group-done .act-item', { hasText: title }).getByRole('button', { name: 'Reabrir' }).click();
    await expect(page.locator('#act-group-today .act-item', { hasText: title })).toBeVisible();

    page.once('dialog', d => d.accept());
    await item(page, `Ligar para confirmar proposta ${fx.u}`).getByRole('button', { name: 'Excluir atividade' }).click();
    await expect(item(page, `Ligar para confirmar proposta ${fx.u}`)).toHaveCount(0);
    expect(activities().some(a => a.title.startsWith('Ligar para confirmar proposta'))).toBe(false);
  });

  test('nova atividade com lead, para amanhã', async ({ page }, testInfo) => {
    await login(page);
    await page.goto('/activities');
    await page.locator('#btn-new-activity').click();
    await waitModal(page, 'activityModal');
    await page.locator('#act-title').fill(`Mandar proposta revisada ${fx.u}`);
    await page.locator('#act-type').selectOption('followup');
    const tomorrow = new Date(Date.now() + 86400000);
    const ymd = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}`;
    await page.locator('#act-new-date').fill(ymd);
    await page.locator('#act-new-time').fill('14:30');
    await page.locator('#act-lead-search').fill('Ana Retorno');
    const option = page.locator('#act-lead-results button', { hasText: fx.leadName });
    await expect(option).toBeVisible();
    await option.click();
    await expect(page.locator('#act-lead-id')).toHaveValue(String(fx.leadId));
    await page.locator('#act-notes').fill('Ela pediu desconto no plano anual.');
    await page.screenshot({ path: testInfo.outputPath('nova-atividade.png') });
    await Promise.all([page.waitForURL(new RegExp(`date=${ymd}`)), page.locator('#act-save').click()]);

    const card = page.locator('#act-group-today .act-item', { hasText: `Mandar proposta revisada ${fx.u}` });
    await expect(card).toBeVisible();
    await expect(card).toContainText('14:30');
    await expect(card).toContainText('Follow-up');
    await expect(card).toContainText(fx.leadName);
    await expect(card).toContainText('desconto no plano anual');
    const saved = activities().find(a => a.title === `Mandar proposta revisada ${fx.u}`);
    expect(saved.activity_type).toBe('followup');
    expect(+saved.contact_id).toBe(fx.leadId);
    expect(saved.due_at).toBe(`${ymd} 14:30:00`);
    // Não aparece hoje (é de amanhã)
    await page.getByRole('link', { name: 'Hoje' }).click();
    await expect(item(page, `Mandar proposta revisada ${fx.u}`)).toHaveCount(0);
  });

  test('sem título não salva', async ({ page }) => {
    await login(page);
    await page.goto('/activities');
    await page.locator('#btn-new-activity').click();
    await waitModal(page, 'activityModal');
    let msg = '';
    page.once('dialog', d => { msg = d.message(); d.accept(); });
    await page.locator('#act-save').click();
    await expect.poll(() => msg).toContain('Informe o que precisa ser feito');
  });

  test('sequência: opção de criar a atividade quando o lead responder vai no salvar', async ({ page }) => {
    await login(page);
    await page.goto(`/sequences/edit/${fx.seqWa}`);
    await page.getByRole('button', { name: /Configurações/ }).click();
    await expect(page.locator('#seq-config.show')).toBeVisible();
    const toggle = page.locator('#seq-reply-activity');
    await expect(toggle).toBeChecked();
    await expect(page.locator('#seq-reply-activity-wrap')).toContainText('Responder o cliente');
    await toggle.uncheck();
    // O banco local está sem colunas antigas da sequência: a resposta do servidor é simulada.
    let posted = '';
    await page.route('**/sequences/save', async route => {
      posted = route.request().postData() || '';
      await route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, id: fx.seqWa }) });
    });
    await page.evaluate(() => (window as any).saveSeq());
    await expect.poll(() => posted).toContain('reply_creates_activity');
    expect(posted).toMatch(/name="reply_creates_activity"\r\n\r\n0\r\n/);
  });

  test('caixa de entrada: e-mails programados até o fim do dia', async ({ page }, testInfo) => {
    await login(page);
    await page.goto(`/prospection/inbox?account_id=${fx.accountId}`);
    const box = page.locator('#inbox-scheduled');
    await expect(box).toBeVisible();
    await expect(page.locator('#inbox-scheduled-count')).toHaveText('2'); // limite diário 2
    await expect(box).toContainText('programados para sair até o fim do dia');
    await expect(page.locator('#inbox-scheduled-later')).toContainText('+1 fica para depois');
    await box.getByRole('button', { name: 'Ver por sequência' }).click();
    const detail = page.locator('#inbox-scheduled-detail');
    await expect(detail).toBeVisible();
    await expect(detail).toContainText(`E2E Seq Email ${fx.u}`);
    await expect(detail).toContainText('limite diário da sequência');
    await page.screenshot({ path: testInfo.outputPath('caixa-programados.png') });
  });
});

for (const width of [390, 320]) {
  test.describe(`celular ${width}px`, () => {
    test.use({ viewport: { width, height: 760 }, isMobile: true, hasTouch: true });

    test('atividades, formulário e contador da caixa cabem na tela', async ({ page }, testInfo) => {
      await login(page);
      await page.goto('/activities');
      await expect(page.locator('#act-group-today .act-item').first()).toBeVisible();
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      expect(overflow).toBeLessThanOrEqual(1);
      const cardBox = await page.locator('#act-group-today .act-item').first().boundingBox();
      expect(cardBox!.x + cardBox!.width).toBeLessThanOrEqual(width + 1);
      await page.screenshot({ path: testInfo.outputPath(`atividades-${width}.png`), fullPage: true });

      await page.locator('#btn-new-activity').click();
      await waitModal(page, 'activityModal');
      const modalOverflow = await page.locator('#activityModal .modal-body').evaluate(el => el.scrollWidth - el.clientWidth);
      expect(modalOverflow).toBeLessThanOrEqual(1);
      await page.screenshot({ path: testInfo.outputPath(`nova-atividade-${width}.png`) });
      await page.locator('#activityModal .btn-close').click();
      await expect(page.locator('#activityModal')).toBeHidden();

      await page.goto(`/prospection/inbox?account_id=${fx.accountId}`);
      await expect(page.locator('#inbox-scheduled')).toBeVisible();
      await page.locator('#inbox-scheduled').getByRole('button', { name: 'Ver por sequência' }).click();
      await expect(page.locator('#inbox-scheduled-detail')).toBeVisible();
      const inboxOverflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      expect(inboxOverflow).toBeLessThanOrEqual(1);
      await page.screenshot({ path: testInfo.outputPath(`caixa-programados-${width}.png`) });

      await page.goto(`/sequences/edit/${fx.seqWa}`);
      await page.getByRole('button', { name: /Configurações/ }).click();
      await expect(page.locator('#seq-config.show')).toBeVisible();
      await page.locator('#seq-reply-activity-wrap').scrollIntoViewIfNeeded();
      const tBox = await page.locator('#seq-reply-activity-wrap').boundingBox();
      expect(tBox!.x + tBox!.width).toBeLessThanOrEqual(width + 1);
      await page.screenshot({ path: testInfo.outputPath(`sequencia-atividade-${width}.png`) });
    });
  });
}
