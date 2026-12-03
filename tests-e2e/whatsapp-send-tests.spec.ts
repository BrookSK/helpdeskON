import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: Teste de envio do WhatsApp (WhatsApp > Teste de envio).
 * - Criar, validar, ligar/desligar, editar e excluir um teste pela tela.
 * - "Enviar agora" e o cron (/cron/runSendTests) registram o envio no histórico.
 *   O servidor E2E roda com HELPDESK_E2E=1: nada sai de verdade, o envio falha com
 *   "Ambiente de teste" e a falha fica registrada (é isso que se confere).
 * - Só super_admin acessa.
 * - Celular: a tela e o formulário cabem sem rolagem lateral.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/whatsapp-send-tests-fixture.php';

type U = { id: number; email: string; password: string; name: string };
type Fixture = { u: string; admin: U; analyst: U; instances: { id: number; label: string }[] };
type Row = {
  id: number; name: string; phone: string; message: string; instance_ids: string; mode: string;
  interval_minutes: number; is_active: number; next_run_at: string | null; last_run_at: string | null;
  last_instance_id: number | null; sent_count: number; fail_count: number;
};
type Log = { id: number; instance_id: number; instance_label: string; phone: string; message: string; ok: number; error: string | null; source: string };

function php(args: string[]): string {
  return execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}
const rows = (): Row[] => JSON.parse(php(['rows', JSON.stringify(fx)]));
const logs = (id: number): Log[] => JSON.parse(php(['logs', JSON.stringify(fx), String(id)]));

let fx: Fixture;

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

async function waitModal(page: Page, id: string) {
  await expect(page.locator(`#${id}.show`)).toBeVisible();
  await expect.poll(() => page.locator(`#${id}`).evaluate(el => {
    const dialog = el.querySelector('.modal-dialog') as HTMLElement;
    return getComputedStyle(el).opacity === '1' && getComputedStyle(dialog).transform === 'none';
  })).toBe(true);
}

async function openPage(page: Page) {
  await page.goto('/whatsapp/sendTests');
  await expect(page.locator('#st-new')).toBeVisible();
  await expect(page.locator('#st-body')).not.toContainText('Carregando');
}

/** Abre o formulário e preenche. `instances` = índices (0 = Alfa, 1 = Beta) das conexões a marcar. */
async function fillForm(page: Page, f: {
  name?: string; phone?: string; interval?: string; message?: string; instances?: number[]; mode?: 'alternate' | 'all';
}) {
  if (f.name !== undefined) await page.locator('#st-name').fill(f.name);
  if (f.phone !== undefined) await page.locator('#st-phone').fill(f.phone);
  if (f.interval !== undefined) await page.locator('#st-interval').fill(f.interval);
  if (f.message !== undefined) await page.locator('#st-message').fill(f.message);
  if (f.instances) {
    for (const [i, inst] of fx.instances.entries()) {
      const box = page.locator(`#st-inst-${inst.id}`);
      if (f.instances.includes(i)) await box.check(); else await box.uncheck();
    }
  }
  if (f.mode) await page.locator(f.mode === 'all' ? '#st-mode-all' : '#st-mode-alt').check();
}

async function createTest(page: Page, f: Parameters<typeof fillForm>[1]) {
  await page.locator('#st-new').click();
  await waitModal(page, 'stModal');
  await fillForm(page, f);
  await page.locator('#st-save').click();
  await expect(page.locator('#stModal')).toBeHidden();
}

const row = (page: Page, id: number) => page.locator(`#st-body tr[data-test-id="${id}"]`);

test.describe('desktop', () => {
  test.use({ viewport: { width: 1366, height: 800 } });

  test('criar: valida o formulário, grava desligado e mostra intervalo e conexões na lista', async ({ page }) => {
    await login(page, fx.admin);
    await openPage(page);
    await expect(page.locator('#st-empty')).toContainText('Nenhum teste');

    await page.locator('#st-new').click();
    await waitModal(page, 'stModal');
    // As duas conexões aparecem para escolher, com o estado de cada uma.
    await expect(page.locator(`label[for="st-inst-${fx.instances[0].id}"]`)).toContainText('conectado');
    await expect(page.locator(`label[for="st-inst-${fx.instances[1].id}"]`)).toContainText('desconectado');
    await expect(page.locator('#st-interval')).toHaveValue('15');
    await expect(page.locator('#st-message')).toHaveValue(/Teste de envio \{data_hora\}/);

    // Número curto demais.
    await fillForm(page, { phone: '555 1234', instances: [0] });
    await page.locator('#st-save').click();
    await expect(page.locator('#st-form-error')).toContainText('DDI e DDD');
    // Sem conexão.
    await fillForm(page, { phone: '5551999991234', instances: [] });
    await page.locator('#st-save').click();
    await expect(page.locator('#st-form-error')).toContainText('pelo menos uma conexão');
    // Intervalo fora da faixa.
    await fillForm(page, { instances: [0, 1], interval: '0' });
    await page.locator('#st-save').click();
    await expect(page.locator('#st-form-error')).toContainText('entre 1 e 1440');
    expect(rows()).toHaveLength(0);

    // Válido: número com máscara, 10 minutos, duas conexões.
    await fillForm(page, { name: `E2E teste ${fx.u}`, phone: '+55 (51) 99999-1234', interval: '10', mode: 'alternate' });
    await page.locator('#st-save').click();
    await expect(page.locator('#stModal')).toBeHidden();

    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({
      name: `E2E teste ${fx.u}`, phone: '5551999991234', interval_minutes: 10, mode: 'alternate',
      instance_ids: `${fx.instances[0].id},${fx.instances[1].id}`, is_active: 0, sent_count: 0, fail_count: 0,
    });
    const r = row(page, saved[0].id);
    await expect(r).toContainText('a cada 10 min');
    await expect(r).toContainText('alternando');
    await expect(r).toContainText(fx.instances[0].label);
    await expect(r).toContainText(fx.instances[1].label);
    await expect(r.locator('.st-state')).toHaveText('Desligado');
  });

  test('ligar e desligar: grava o estado e marca o primeiro envio para já', async ({ page }) => {
    await login(page, fx.admin);
    await openPage(page);
    await createTest(page, { name: `E2E liga ${fx.u}`, phone: '5551999991234', instances: [0] });
    const id = rows()[0].id;

    await row(page, id).locator('.st-toggle').check();
    await expect(row(page, id).locator('.st-state')).toHaveText('Ligado');
    await expect(row(page, id)).toContainText('Próximo:');
    let t = rows()[0];
    expect(t.is_active).toBe(1);
    expect(t.next_run_at).not.toBeNull();

    await row(page, id).locator('.st-toggle').uncheck();
    await expect(row(page, id).locator('.st-state')).toHaveText('Desligado');
    t = rows()[0];
    expect(t.is_active).toBe(0);
    expect(t.next_run_at).toBeNull();
  });

  test('editar: carrega os dados, salva o novo intervalo, modo e conexões', async ({ page }) => {
    await login(page, fx.admin);
    await openPage(page);
    await createTest(page, { name: `E2E edita ${fx.u}`, phone: '5551999991234', interval: '15', instances: [0, 1], mode: 'alternate' });
    const id = rows()[0].id;

    await row(page, id).locator('.st-edit').click();
    await waitModal(page, 'stModal');
    await expect(page.locator('#st-modal-title')).toHaveText('Editar teste de envio');
    await expect(page.locator('#st-name')).toHaveValue(`E2E edita ${fx.u}`);
    await expect(page.locator('#st-phone')).toHaveValue('5551999991234');
    await expect(page.locator('#st-interval')).toHaveValue('15');
    await expect(page.locator(`#st-inst-${fx.instances[0].id}`)).toBeChecked();
    await expect(page.locator(`#st-inst-${fx.instances[1].id}`)).toBeChecked();
    await expect(page.locator('#st-mode-alt')).toBeChecked();

    await fillForm(page, { interval: '30', instances: [1], mode: 'all', message: 'Mensagem nova {numero}' });
    await page.locator('#st-save').click();
    await expect(page.locator('#stModal')).toBeHidden();

    const saved = rows();
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({
      id, interval_minutes: 30, mode: 'all', instance_ids: String(fx.instances[1].id), message: 'Mensagem nova {numero}',
    });
    await expect(row(page, id)).toContainText('a cada 30 min');
    await expect(row(page, id)).not.toContainText(fx.instances[0].label);
  });

  test('"Enviar agora" segue o rodízio e registra no histórico (envio real fica bloqueado no E2E)', async ({ page }) => {
    await login(page, fx.admin);
    await openPage(page);
    await createTest(page, { name: `E2E agora ${fx.u}`, phone: '5551999991234', instances: [0, 1], mode: 'alternate', message: 'Oi {numero} via {conexao}' });
    const id = rows()[0].id;

    const dialogs: string[] = [];
    page.on('dialog', d => { dialogs.push(d.message()); void d.accept(); });

    await row(page, id).locator('.st-now').click();
    await expect.poll(() => logs(id).length).toBe(1);
    await row(page, id).locator('.st-now').click();
    await expect.poll(() => logs(id).length).toBe(2);

    const l = logs(id);
    expect(l[0]).toMatchObject({ instance_id: fx.instances[0].id, ok: 0, source: 'manual', phone: '5551999991234' });
    expect(l[1]).toMatchObject({ instance_id: fx.instances[1].id, ok: 0, source: 'manual' }); // rodízio: trocou de conexão
    expect(l[0].message).toBe(`Oi 1 via ${fx.instances[0].label}`);
    expect(l[1].message).toBe(`Oi 2 via ${fx.instances[1].label}`);
    expect(l[0].error).toContain('Ambiente de teste');
    expect(dialogs.join('\n')).toContain('Falhou');
    const t = rows()[0];
    expect(t).toMatchObject({ sent_count: 0, fail_count: 2, is_active: 0 });

    await expect(row(page, id)).toContainText('2 falhas');
    await row(page, id).locator('.st-log').click();
    await waitModal(page, 'stLogModal');
    await expect(page.locator('#st-log-body tr')).toHaveCount(2);
    await expect(page.locator('#st-log-body')).toContainText('falhou');
    await expect(page.locator('#st-log-body')).toContainText('Ambiente de teste');
    await expect(page.locator('#st-log-body')).toContainText(fx.instances[1].label);
  });

  test('cron: teste ligado e vencido envia, grava o histórico e agenda o próximo para daqui a N minutos', async ({ page }) => {
    await login(page, fx.admin);
    await openPage(page);
    await createTest(page, { name: `E2E cron ${fx.u}`, phone: '5551999991234', interval: '20', instances: [0, 1], mode: 'all' });
    const id = rows()[0].id;
    await row(page, id).locator('.st-toggle').check();
    await expect(row(page, id).locator('.st-state')).toHaveText('Ligado');
    php(['age', JSON.stringify(fx), String(id)]);

    const token = php(['token']);
    const url = '/cron/runSendTests' + (token ? `?token=${encodeURIComponent(token)}` : '');
    const res = await page.request.get(url);
    expect(res.ok()).toBe(true);
    const body = await res.json();
    expect(body.success).toBe(true);
    expect(body.send_tests.claimed).toBeGreaterThanOrEqual(1);

    // Modo "todas": uma tentativa por conexão no mesmo ciclo.
    const l = logs(id);
    expect(l).toHaveLength(2);
    expect(l.map(x => x.instance_id).sort()).toEqual([fx.instances[0].id, fx.instances[1].id].sort());
    expect(l.every(x => x.source === 'cron')).toBe(true);

    const t = rows()[0];
    expect(t.fail_count).toBe(2);
    const diff = (new Date(t.next_run_at!.replace(' ', 'T')).getTime() - new Date(t.last_run_at!.replace(' ', 'T')).getTime()) / 1000;
    expect(Math.abs(diff - 20 * 60)).toBeLessThanOrEqual(5); // próximo = último envio + 20 min

    // Chamar o cron de novo antes de vencer não repete o envio.
    const again = await page.request.get(url);
    expect(again.ok()).toBe(true);
    expect(logs(id)).toHaveLength(2);
  });

  test('cron: teste desligado não envia mesmo vencido', async ({ page }) => {
    await login(page, fx.admin);
    await openPage(page);
    await createTest(page, { name: `E2E off ${fx.u}`, phone: '5551999991234', instances: [0] });
    const id = rows()[0].id;
    php(['age', JSON.stringify(fx), String(id)]);
    const token = php(['token']);
    const res = await page.request.get('/cron/runSendTests' + (token ? `?token=${encodeURIComponent(token)}` : ''));
    expect(res.ok()).toBe(true);
    expect(logs(id)).toHaveLength(0);
  });

  test('excluir: pede confirmação e apaga o teste com o histórico', async ({ page }) => {
    await login(page, fx.admin);
    await openPage(page);
    await createTest(page, { name: `E2E exclui ${fx.u}`, phone: '5551999991234', instances: [0] });
    const id = rows()[0].id;

    let asked = '';
    page.once('dialog', d => { asked = d.message(); void d.dismiss(); });
    await row(page, id).locator('.st-del').click();
    await expect.poll(() => asked).toContain(`E2E exclui ${fx.u}`);
    expect(rows()).toHaveLength(1); // cancelou: continua

    page.once('dialog', d => { void d.accept(); });
    await row(page, id).locator('.st-del').click();
    await expect(row(page, id)).toHaveCount(0);
    expect(rows()).toHaveLength(0);
  });

  test('permissões: analista não acessa a tela nem as ações; super_admin vê os atalhos no WhatsApp', async ({ page, browser }) => {
    await login(page, fx.admin);
    await page.goto('/whatsapp/chat');
    await expect(page.locator('#btn-send-tests')).toBeVisible();
    await page.goto('/whatsapp');
    await expect(page.locator('#btn-send-tests-conn')).toBeVisible();
    await page.locator('#btn-send-tests-conn').click();
    await expect(page).toHaveURL(/whatsapp\/sendTests/);

    const ctx = await browser.newContext({ viewport: { width: 1366, height: 800 } });
    const ap = await ctx.newPage();
    await login(ap, fx.analyst);
    await ap.goto('/whatsapp/sendTests');
    await expect(ap).not.toHaveURL(/sendTests/); // volta ao painel
    await ap.goto('/whatsapp/chat');
    await expect(ap.locator('#btn-send-tests')).toHaveCount(0);

    const token = await ap.locator('meta[name="csrf-token"]').getAttribute('content');
    const headers = { 'X-CSRF-Token': token || '', 'X-Requested-With': 'XMLHttpRequest' };
    const save = await ap.request.post('/whatsapp/saveSendTest', {
      headers, form: { phone: '5551999991234', instance_ids: String(fx.instances[0].id), name: 'invasor' },
    });
    expect(save.status()).toBe(403);
    const data = await ap.request.get('/whatsapp/sendTestsData', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    expect(data.status()).toBe(403);
    expect(rows()).toHaveLength(0);
    await ctx.close();
  });
});

for (const width of [320, 390]) {
  test.describe(`celular ${width}px`, () => {
    test.use({ viewport: { width, height: 800 } });

    test('lista, ações e formulário cabem na tela', async ({ page }, testInfo) => {
      await login(page, fx.admin);
      await openPage(page);
      await createTest(page, { name: `E2E celular ${fx.u}`, phone: '5551999991234', instances: [0, 1], mode: 'all' });
      const id = rows()[0].id;

      const over = await page.evaluate(() => ({ iw: window.innerWidth, doc: document.documentElement.scrollWidth }));
      expect(over.doc).toBeLessThanOrEqual(over.iw);
      await page.screenshot({ path: testInfo.outputPath(`wst-${width}-lista.png`) });
      // No celular a linha vira um cartão: interruptor e botões ficam na tela, sem rolar para o lado.
      for (const sel of ['.st-toggle', '.st-now', '.st-log', '.st-edit', '.st-del']) {
        const el = row(page, id).locator(sel);
        await expect(el).toBeVisible();
        const b = await el.boundingBox();
        expect(b!.x, sel).toBeGreaterThanOrEqual(0);
        expect(b!.x + b!.width, sel).toBeLessThanOrEqual(width);
      }
      const card = await row(page, id).boundingBox();
      expect(card!.x + card!.width).toBeLessThanOrEqual(width);

      await row(page, id).locator('.st-edit').click();
      await waitModal(page, 'stModal');
      const dlg = await page.locator('#stModal .modal-content').boundingBox();
      expect(dlg!.x).toBeGreaterThanOrEqual(0);
      expect(dlg!.x + dlg!.width).toBeLessThanOrEqual(width);
      for (const sel of ['#st-name', '#st-phone', '#st-interval', '#st-message', '#st-save']) {
        const b = await page.locator(sel).boundingBox();
        expect(b!.x, sel).toBeGreaterThanOrEqual(0);
        expect(b!.x + b!.width, sel).toBeLessThanOrEqual(width);
      }
      await page.screenshot({ path: testInfo.outputPath(`wst-${width}-form.png`) });
      await page.locator('#stModal [data-bs-dismiss="modal"]').first().click();
      await expect(page.locator('#stModal')).toBeHidden();

      await row(page, id).locator('.st-log').click();
      await waitModal(page, 'stLogModal');
      const lg = await page.locator('#stLogModal .modal-content').boundingBox();
      expect(lg!.x + lg!.width).toBeLessThanOrEqual(width);
    });
  });
}
