import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: Métricas Sociais (só Zernio) e Comentários e DMs.
 * As métricas vêm do cache preenchido pela fixture (a tela não chama a Zernio).
 * Na aba de comentários as chamadas do navegador são simuladas (page.route);
 * o servidor desses endpoints é coberto pelo teste de integração.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/social-zernio-fixture.php';

type Fixture = { userId: number; email: string; password: string; connId: number; acc: number; u: string };
const php = (args: string[]) => execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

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

test('Métricas Sociais mostram só a Zernio, com período curto e explicações', async ({ page }) => {
  await login(page);
  await page.goto('/buffer/dashboard');
  await expect(page).toHaveURL(/social\/metrics/);
  await expect(page.locator('.sidebar a.nav-link.active, a.nav-link.active').filter({ hasText: 'Métricas Sociais' })).toBeVisible();

  await expect(page.locator('#sm-source')).toContainText('Fonte: Zernio');
  await expect(page.locator('#sm-source-text')).toContainText('consultado às');
  await expect(page.locator('#sm-chips button.on')).toHaveText('7 dias');
  await expect(page.locator('#sm-period-text')).toContainText('(7 dias)');

  const reach = page.locator('[data-kpi="reach"]');
  await expect(reach.locator('.val')).toHaveText('1.500');
  await expect(reach.locator('.delta')).toContainText('▲ 50% vs. 7 dias anteriores');
  await expect(reach.locator('.help')).toContainText('Pessoas diferentes');
  await expect(page.locator('[data-kpi="followers"] .val')).toHaveText('3.210');
  await expect(page.locator('[data-kpi="followers"] .delta')).toContainText('+12 no período');
  await expect(page.locator('[data-kpi="interactions"] .val')).toHaveText('100');

  // Conta com foto quebrada mostra a inicial.
  const row = page.locator(`#sm-accounts tr[data-account="${fx.acc}"]`);
  await expect(row).toContainText(`ON Social ${fx.u}`);
  await expect(row.locator('.sm-avatar')).toHaveText('O');
  await expect(row.locator('.sm-avatar img')).toHaveCount(0);

  await expect(page.locator('#sm-posts')).toContainText(`Post campeão ${fx.u}`);
  await expect(page.locator('#sm-posts a')).toHaveAttribute('href', 'https://instagram.com/p/e2e');
  await expect(page.locator('#sm-alerts .sm-alert.err')).toHaveCount(0);
  await expect(page.locator('body')).not.toContainText('Buffer');

  // Tabela do dia a dia.
  await page.locator('#sm-toggle-table').click();
  await expect(page.locator('#sm-daily-table tbody tr')).toHaveCount(7);

  // Outro período.
  await page.locator('#sm-chips button', { hasText: '14 dias' }).click();
  await expect(reach.locator('.val')).toHaveText('3.000');
  await expect(page.locator('#sm-period-text')).toContainText('(14 dias)');
  await page.screenshot({ path: 'tests-e2e/.artifacts/social-metrics.png', fullPage: true });
});

test('Comentários e DMs: responder um comentário', async ({ page }) => {
  const now = new Date().toISOString().slice(0, 19).replace('T', ' ');
  const replies: string[] = [];
  let replied = false;
  await page.route('**/social/inboxPosts**', (r) => r.fulfill({ json: { ok: true, next_cursor: null, posts: [
    { id: 'post_1', platform: 'instagram', content: 'Lançamento do e-book', picture: null, permalink: 'https://instagram.com/p/1', created_at: now, comment_count: 2 },
  ] } }));
  await page.route('**/social/inboxComments**', (r) => r.fulfill({ json: { ok: true, post: { text: 'Lançamento do e-book', thumbnail: null, permalink: 'https://instagram.com/p/1' }, comments: [
    { row_id: 11, id: 'c1', message: 'Quero o e-book!', created_at: now, author: { name: 'Maria Silva', username: 'maria', picture: null },
      is_owner: false, is_hidden: false, can_reply: true, can_hide: true, can_dm: false, dm_platform: true, replied_at: now, replied_by: null,
      reply_text: 'Te mandei!', auto: true, rule_name: 'E-book', dm_sent_at: now, dm_by: null, replies: [] },
    { row_id: 12, id: 'c2', message: 'Qual o preço?', created_at: now, author: { name: 'João Souza', username: 'joao', picture: null },
      is_owner: false, is_hidden: false, can_reply: true, can_hide: true, can_dm: true, dm_platform: true,
      replied_at: replied ? now : null, replied_by: replied ? 'Equipe' : null, reply_text: null, auto: false, rule_name: null, dm_sent_at: null, dm_by: null, replies: [] },
  ] } }));
  await page.route('**/social/commentReply', async (r) => {
    replies.push(r.request().postData() || '');
    replied = true;
    await r.fulfill({ json: { ok: true } });
  });

  await login(page);
  await page.goto('/social/inbox');
  await expect(page.locator('a.nav-link.active')).toContainText('Comentários e DMs');
  await expect(page.locator(`#ci-accs [data-acc="${fx.acc}"]`)).toHaveClass(/on/);
  await page.locator('#ci-posts [data-post="post_1"]').click();

  const maria = page.locator('.ci-c[data-row="11"]');
  await expect(maria).toContainText('resposta automática · E-book');
  await expect(maria).toContainText('DM enviada (automática)');
  await expect(maria.locator('button', { hasText: 'Mensagem direta' })).toBeDisabled();

  const joao = page.locator('.ci-c[data-row="12"]');
  await joao.locator('[data-act="reply"]').click();
  await joao.locator('textarea').fill('Oi João, te chamei no direct');
  await joao.locator('[data-send="reply"]').click();
  await expect(joao).toContainText('respondido por Equipe');
  expect(replies).toHaveLength(1);
  expect(replies[0]).toContain('Oi João, te chamei no direct');
  expect(replies[0]).toContain('12');

  // Mensagem direta: o servidor recusa e a tela mostra o motivo.
  const dms: string[] = [];
  await page.route('**/social/commentDm', async (r) => {
    dms.push(r.request().postData() || '');
    await r.fulfill({ status: 422, json: { ok: false, error: 'Esta pessoa já recebeu a mensagem deste comentário (a rede só deixa uma).' } });
  });
  await joao.locator('[data-act="dm"]').click();
  await expect(joao.locator('textarea')).toHaveAttribute('placeholder', /Mensagem direta para João/);
  await joao.locator('textarea').fill('Oi João, segue o preço');
  await joao.locator('[data-send="dm"]').click();
  await expect(joao.locator('[data-err]')).toContainText('só deixa uma');
  expect(dms).toHaveLength(1);
  expect(dms[0]).toContain('Oi João, segue o preço');
  await page.screenshot({ path: 'tests-e2e/.artifacts/social-inbox.png', fullPage: true });
});

test('Respostas automáticas: criar, desligar e excluir regra', async ({ page }) => {
  await login(page);
  await page.goto('/social/inbox');
  await page.locator('#ci-rules-tab').click();
  await page.locator('#ci-new-rule').click();
  const f = page.locator('#ci-rule-form');
  await f.locator('[name="name"]').fill('E-book E2E');
  // Sem palavras-chave: o servidor recusa e a tela explica.
  await f.locator('[name="reply_text"]').fill('Oi {nome}, te mandei no direct!');
  await f.locator('button[type="submit"]').click();
  await expect(page.locator('#ci-rule-error')).toContainText('palavra-chave');

  await f.locator('[name="keywords"]').fill('quero, eu quero');
  await f.locator('[name="dm_text"]').fill('Aqui está: https://exemplo.com/ebook');
  await f.locator('[name="account_id"]').selectOption(String(fx.acc));
  await f.locator('button[type="submit"]').click();
  await expect(page.locator('#ci-rule-modal')).toBeHidden();

  const card = page.locator('.ci-rule', { hasText: 'E-book E2E' });
  await expect(card).toContainText('quero');
  await expect(card).toContainText(`ON Social ${fx.u}`);
  let rules = JSON.parse(php(['rules', JSON.stringify(fx)]));
  expect(rules).toHaveLength(1);
  expect(rules[0]).toMatchObject({ keywords: 'quero, eu quero', match_type: 'contains', account_id: fx.acc, is_active: 1 });

  await card.locator('[data-toggle]').uncheck();
  await expect(page.locator('.ci-rule.off', { hasText: 'E-book E2E' })).toBeVisible();
  rules = JSON.parse(php(['rules', JSON.stringify(fx)]));
  expect(rules[0].is_active).toBe(0);

  page.once('dialog', (d) => d.accept());
  await page.locator('.ci-rule', { hasText: 'E-book E2E' }).locator('[data-del]').click();
  await expect(page.locator('.ci-rule', { hasText: 'E-book E2E' })).toHaveCount(0);
  expect(JSON.parse(php(['rules', JSON.stringify(fx)]))).toHaveLength(0);
});
