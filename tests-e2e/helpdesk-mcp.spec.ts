import { test, expect, APIRequestContext } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/** E2E do MCP (change helpdesk-mcp): cria o token em Minha Conta, consulta pelo endpoint e revoga. */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const php = (args: string[]) => execFileSync(PHP, ['tests-e2e/helpdesk-mcp-fixture.php', ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

let fx: { u: string; pass: string; email: string; card: number };
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

const rpc = (request: APIRequestContext, token: string, method: string, params: object = {}, headers: Record<string, string> = {}) =>
  request.post('/mcp', { headers: { 'X-Helpdesk-Token': token, Accept: 'application/json, text/event-stream', ...headers }, data: { jsonrpc: '2.0', id: 1, method, params } });

test('cria o token, consulta o card e perde o acesso ao revogar', async ({ page, request }) => {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.email);
  await page.locator('input[name="password"]').fill(fx.pass);
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.locator('button[type="submit"]').click()]);

  await page.goto('/account');
  await page.locator('#mcp-name').fill('E2E');
  await page.locator('#mcp-card button', { hasText: 'Criar token' }).click();
  const token = await page.locator('#mcp-token').inputValue();
  expect(token).toMatch(/^hdmcp_[0-9a-f]{64}$/);
  await expect(page.locator('#mcp-cmd')).toHaveValue(new RegExp('claude mcp add --transport http'));
  await page.locator('#mcp-card').screenshot({ path: 'tests-e2e/.artifacts/helpdesk-mcp.png' });
  await page.reload();
  await expect(page.locator('#mcp-new')).toHaveCount(0);

  const init = await rpc(request, token, 'initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'e2e', version: '1' } });
  expect(init.status()).toBe(200);
  expect((await init.json()).result.serverInfo.name).toBe('helpdesk-on');
  const call = await rpc(request, token, 'tools/call', { name: 'consultar_card', arguments: { id: fx.card } });
  const text = (await call.json()).result.content[0].text;
  expect(text).toContain(`Card MCP ${fx.u}`);
  expect(text).toContain('Regra combinada');

  expect((await request.post('/mcp', { headers: { 'X-Helpdesk-Token': token }, data: { jsonrpc: '2.0', method: 'notifications/initialized' } })).status()).toBe(202);
  expect((await request.get('/mcp')).status()).toBe(405);
  expect((await request.get('/.well-known/oauth-protected-resource')).status()).toBe(404);
  expect((await rpc(request, 'hdmcp_errado', 'tools/list')).status()).toBe(401);
  expect((await rpc(request, token, 'tools/list', {}, { Origin: 'https://outro.example' })).status()).toBe(403);

  await page.reload();
  await page.locator('#mcp-card summary', { hasText: 'Últimas consultas' }).click();
  await expect(page.locator('#mcp-recent')).toContainText('consultar_card');

  page.once('dialog', (d) => d.accept());
  await page.locator('#mcp-card button', { hasText: 'Revogar' }).click();
  await expect(page.locator('#mcp-card button', { hasText: 'Revogar' })).toHaveCount(0);
  expect((await rpc(request, token, 'tools/list')).status()).toBe(401);
});
