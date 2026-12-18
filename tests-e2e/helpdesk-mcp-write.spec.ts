import { test, expect, APIRequestContext } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E das alterações pelo MCP (change helpdesk-mcp-alteracoes): cria o token com
 * "Permitir alterações", altera o card pelo endpoint, desliga e liga a chave na tela
 * e confere o "via Claude" no histórico do card. Não mexe em datas nem responsáveis,
 * para não gerar aviso à equipe do banco local.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const php = (args: string[]) => execFileSync(PHP, ['tests-e2e/helpdesk-mcp-fixture.php', ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

let fx: { u: string; pass: string; email: string; card: number };
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

const rpc = async (request: APIRequestContext, token: string, method: string, params: object = {}) => {
  const r = await request.post('/mcp', { headers: { 'X-Helpdesk-Token': token }, data: { jsonrpc: '2.0', id: 1, method, params } });
  expect(r.status()).toBe(200);
  return (await r.json()).result;
};
const names = async (request: APIRequestContext, token: string) => (await rpc(request, token, 'tools/list')).tools.map((t: { name: string }) => t.name);
const call = (request: APIRequestContext, token: string, name: string, args: object) => rpc(request, token, 'tools/call', { name, arguments: args });

test('liga as alterações no token, altera o card e mostra "via Claude"', async ({ page, request }) => {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.email);
  await page.locator('input[name="password"]').fill(fx.pass);
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.locator('button[type="submit"]').click()]);

  await page.goto('/account');
  await page.locator('#mcp-name').fill('E2E alterações');
  await page.locator('#mcp-write').check();
  await page.locator('#mcp-card button', { hasText: 'Criar token' }).click();
  const token = await page.locator('#mcp-token').inputValue();
  const row = page.locator('#mcp-card tbody tr', { hasText: 'E2E alterações' });
  await expect(row).toContainText('Pode alterar');

  expect(await names(request, token)).toEqual(expect.arrayContaining(['alterar_card', 'comentar_card', 'adicionar_tarefa', 'marcar_tarefa']));
  const changed = await call(request, token, 'alterar_card', { id: fx.card, status: 'in_progress', prioridade: 'high' });
  expect(changed.isError).toBe(false);
  expect(changed.content[0].text).toContain('Status: Aberto → Em andamento');
  expect((await call(request, token, 'comentar_card', { id: fx.card, texto: 'Comentário pelo Claude' })).isError).toBe(false);
  expect((await call(request, token, 'adicionar_tarefa', { id: fx.card, titulo: 'Tarefa pelo Claude' })).isError).toBe(false);

  // Desligar: some da lista e a chamada explica como ligar.
  await row.locator('button', { hasText: 'Desligar' }).click();
  await expect(row).toContainText('Só consulta');
  expect(await names(request, token)).not.toContain('alterar_card');
  const refused = await call(request, token, 'alterar_card', { id: fx.card, status: 'completed' });
  expect(refused.isError).toBe(true);
  expect(refused.content[0].text).toContain('Permitir alterações');

  // Ligar de novo pede confirmação.
  page.once('dialog', (d) => d.accept());
  await row.locator('button', { hasText: 'Permitir' }).click();
  await expect(row).toContainText('Pode alterar');
  expect(await names(request, token)).toContain('alterar_card');
  await page.locator('#mcp-card').screenshot({ path: 'tests-e2e/.artifacts/helpdesk-mcp-write.png' });

  await page.goto(`/planning?card=${fx.card}`);
  await expect(page.locator('#cardDetailModal')).toBeVisible();
  await page.locator('#tab-historico').click();
  await expect(page.locator('#pane-historico.show.active')).toBeVisible();
  await expect(page.locator('#detail-history .badge', { hasText: 'via Claude' }).first()).toBeVisible();
  await expect(page.locator('#detail-history')).toContainText('Em andamento');
  await page.waitForTimeout(400);
  await page.locator('#cardDetailModal .modal-content').screenshot({ path: 'tests-e2e/.artifacts/helpdesk-mcp-write-history.png' });
});
