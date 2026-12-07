import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: pedido da Evelyn para o Dashboard CRM — números reais de e-mail.
 * Período escolhido, totais (enviados, abertos, clicados, respondidos,
 * inválidos, leads adicionados), dia a dia, por etapa (E-mail 1, follow-ups),
 * por e-mail (agrupado pelo bloco, mesmo com o nome do lead no assunto) e por
 * campanha, com os destaques.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/email-report-fixture.php';

type Fixture = { u: string; d1: string; d2: string; sequenceId: number; campaignId: number; admin: { id: number; email: string; password: string } };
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

const reportUrl = () => `/crm/dashboard?period=custom&start=${fx.d1}&end=${fx.d2}`;
const metric = (page: Page, key: string) => page.locator(`#email-totals [data-metric="${key}"]`);

test.describe('desktop', () => {
  test.use({ viewport: { width: 1366, height: 900 } });

  test('totais, dia a dia, etapas, e-mails e campanhas com os números do período', async ({ page }, testInfo) => {
    await login(page);
    await page.goto(reportUrl());
    const rep = page.locator('#email-report');
    await expect(rep).toContainText('10/04/2031 a 11/04/2031');

    // 6 E-mail 1 + 5 follow-ups
    await expect(metric(page, 'sent')).toHaveText('11');
    await expect(page.locator('#email-totals')).toContainText('6 1º contato · 5 follow-ups');
    await expect(metric(page, 'opened')).toHaveText('9');
    await expect(page.locator('#email-totals')).toContainText('81,8% de abertura');
    await expect(metric(page, 'replied')).toHaveText('2');
    await expect(metric(page, 'invalid')).toHaveText('1');
    await expect(metric(page, 'leads_new')).toHaveText('6');

    // Dia a dia (mais recente primeiro)
    const d2 = page.locator(`#email-daily tr[data-day="${fx.d2}"]`);
    const d1 = page.locator(`#email-daily tr[data-day="${fx.d1}"]`);
    await expect(d2.locator('[data-col="sent"]')).toHaveText('5');
    await expect(d2.locator('[data-col="opened"]')).toContainText('5 (100%)');
    await expect(d1.locator('[data-col="sent"]')).toHaveText('6');
    await expect(d1.locator('[data-col="replied"]')).toContainText('1');
    await expect(d1.locator('[data-col="invalid"]')).toHaveText('1');
    await expect(d1.locator('[data-col="leads_new"]')).toHaveText('6');
    await expect(page.locator('#email-daily tbody tr').first()).toHaveAttribute('data-day', fx.d2);

    // Por etapa
    await expect(page.locator('#email-steps tr[data-step="1"]')).toContainText('E-mail 1 (primeiro contato)');
    await expect(page.locator('#email-steps tr[data-step="1"]')).toContainText('6');
    await expect(page.locator('#email-steps tr[data-step="2"]')).toContainText('E-mail 2 (1º follow-up)');
    await expect(page.locator('#email-steps tr[data-step="2"]')).toContainText('1 (20%)');

    // Por e-mail: 6 assuntos com nomes diferentes = um e-mail só
    const e1 = page.locator(`#email-ranking tr[data-email="s${fx.sequenceId}|e1|"]`);
    await expect(e1).toContainText(`Apresentação ${fx.u} · {{primeiro_nome}}`);
    await expect(e1.locator('td').nth(2)).toHaveText('6');
    const e2 = page.locator(`#email-ranking tr[data-email="s${fx.sequenceId}|e2|"]`);
    await expect(e2).toContainText('mais aberto');
    await expect(page.locator('[data-leader="most_opened"]')).toContainText(`Retomando ${fx.u}`);
    await expect(page.locator('[data-leader="most_opened"]')).toContainText('100% abriram');

    // Por campanha
    const camp = page.locator(`#email-campaigns tr[data-campaign="${fx.campaignId}"]`);
    await expect(camp).toContainText(`E2E Campanha Relatório ${fx.u}`);
    await expect(camp.locator('td').nth(1)).toHaveText('6');
    await expect(camp.locator('td').nth(2)).toHaveText('11');
    await expect(camp).toContainText('2 de 6');
    await expect(page.locator('[data-leader="best_campaign"]')).toContainText(`E2E Campanha Relatório ${fx.u}`);
    await page.screenshot({ path: testInfo.outputPath('relatorio-emails.png'), fullPage: true });
  });

  test('cards de WhatsApp e total de mensagens no mesmo período', async ({ page }) => {
    await login(page);
    await page.goto(reportUrl());
    const wa = (key: string) => page.locator(`#whatsapp-totals [data-metric="${key}"]`);
    await expect(page.locator('#whatsapp-report')).toContainText('10/04/2031 a 11/04/2031');
    // 5 pela sequência (4 no dia 1 + follow-up do Caio) + 1 da equipe; aviso interno não conta
    await expect(wa('sent')).toHaveText('6');
    await expect(page.locator('#whatsapp-totals')).toContainText('5 pela sequência · 1 pela equipe');
    await expect(wa('reached')).toHaveText('5');
    await expect(wa('replied')).toHaveText('2');
    await expect(page.locator('#whatsapp-totals')).toContainText('40% de resposta');
    await expect(wa('received')).toHaveText('2');
    await expect(wa('failed')).toHaveText('1');
    await expect(wa('all_sent')).toHaveText('17');
    await expect(page.locator('#whatsapp-totals')).toContainText('11 e-mails + 6 WhatsApp');

    // Layout em painéis: e-mails e WhatsApp lado a lado; os destaques ficam no topo, acima deles
    const emailTop = await page.locator('#email-panel').evaluate(el => el.getBoundingClientRect().top);
    const waTop = await page.locator('#whatsapp-report').evaluate(el => el.getBoundingClientRect().top);
    const leadersTop = await page.locator('#email-leaders').evaluate(el => el.getBoundingClientRect().top);
    expect(Math.abs(waTop - emailTop)).toBeLessThan(2);
    expect(leadersTop).toBeLessThan(waTop);

    // Só o dia 2: follow-up do Caio + resposta da Bia
    await page.goto(`/crm/dashboard?period=custom&start=${fx.d2}&end=${fx.d2}`);
    await expect(wa('sent')).toHaveText('1');
    await expect(wa('received')).toHaveText('1');
    await expect(wa('failed')).toHaveText('0');
  });

  test('layout em painéis: Leads e Valores, depois e-mails e WhatsApp, com todos os blocos', async ({ page }, testInfo) => {
    await login(page);
    await page.goto(reportUrl());
    await expect(page.locator('#cd-subtitle')).toContainText('10/04/2031 a 11/04/2031');

    for (const [id, title] of [['panel-leads', 'Leads'], ['panel-values', 'Valores'], ['email-panel', 'E-mails'], ['whatsapp-report', 'WhatsApp']]) {
      await expect(page.locator(`#${id} .cd-h`)).toContainText(title);
      await expect(page.locator(`#${id} .cd-src`)).toContainText('Fonte:');
    }
    const top = async (id: string) => (await page.locator(`#${id}`).boundingBox())!.y;
    // Ordem: filtro no topo → destaques (cards de resumo) → Leads/Valores → E-mails/WhatsApp
    expect(await top('email-period-form')).toBeLessThan(await top('email-leaders'));
    expect(await top('email-leaders')).toBeLessThan(await top('panel-leads'));
    expect(Math.abs(await top('panel-leads') - await top('panel-values'))).toBeLessThan(2);
    expect(await top('email-panel')).toBeGreaterThan(await top('panel-leads'));
    await expect(page.locator('#email-period-note')).toContainText('Leads e Valores são de todo o período');
    // Os 3 destaques continuam com o conteúdo do período
    await expect(page.locator('#email-leaders [data-leader]')).toHaveCount(3);

    // Os números de leads e valores continuam lá (mesmos dados de antes)
    for (const key of ['total', 'open', 'converted', 'lost', 'with_label']) {
      await expect(page.locator(`#panel-leads [data-metric="${key}"]`)).toHaveText(/^\d[\d.]*$/);
    }
    for (const key of ['quoted_value', 'converted_value', 'lost_value', 'recovery_value', 'ticket']) {
      await expect(page.locator(`#panel-values [data-metric="${key}"]`)).toHaveText(/^R\$ [\d.]+,\d{2}$/);
    }

    // Nenhum bloco sumiu
    for (const sel of ['#email-leaders', '#email-daily', '#email-steps', '#email-campaigns', '#email-ranking', '#email-how', '#emailTrendChart', '#pieChart', '#trendChart']) {
      await expect(page.locator(sel)).toHaveCount(1);
    }

    // Recolher e abrir um painel
    await page.locator('#panel-leads .cd-toggle').click();
    await expect(page.locator('#panel-leads-body')).toBeHidden();
    await page.locator('#panel-leads .cd-toggle').click();
    await expect(page.locator('#panel-leads-body')).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('dashboard-crm-paineis.png'), fullPage: true });
  });

  test('trocar o período pelos botões e pelas datas', async ({ page }) => {
    await login(page);
    await page.goto(reportUrl());
    await page.locator('#email-period-form a[data-period="today"]').click();
    await expect(page).toHaveURL(/period=today/);
    await expect(page.locator('#email-period-form a[data-period="today"]')).toHaveClass(/active/);
    await expect(page.locator('#email-daily tbody tr')).toHaveCount(1);

    await page.locator('#email-period-form input[name="start"]').fill(fx.d2);
    await page.locator('#email-period-form input[name="end"]').fill(fx.d2);
    await Promise.all([page.waitForURL(/period=custom/), page.locator('#email-period-form button[type="submit"]').click()]);
    await expect(metric(page, 'sent')).toHaveText('5');
    await expect(page.locator('#email-daily tbody tr')).toHaveCount(1);
  });
});

for (const width of [390, 320]) {
  test.describe(`celular ${width}px`, () => {
    test.use({ viewport: { width, height: 800 }, isMobile: true, hasTouch: true });

    test('relatório cabe na tela (tabelas rolam por dentro)', async ({ page }, testInfo) => {
      await login(page);
      await page.goto(reportUrl());
      await expect(metric(page, 'sent')).toHaveText('11');
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      expect(overflow).toBeLessThanOrEqual(1);
      for (const id of ['email-totals', 'email-daily', 'email-campaigns', 'email-ranking']) {
        const box = await page.locator(`#${id}`).evaluate(el => (el.closest('.table-responsive') || el).getBoundingClientRect().right);
        expect(box).toBeLessThanOrEqual(width + 1);
      }
      await page.locator('#email-report').scrollIntoViewIfNeeded();
      await page.screenshot({ path: testInfo.outputPath(`relatorio-emails-${width}.png`), fullPage: true });
    });
  });
}
