import { test, expect, APIRequestContext } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E do WhatsApp pelo MCP (change helpdesk-mcp-whatsapp): lista e lê a conversa
 * pelo endpoint e confirma que, sem "Permitir alterações", nada é enviado.
 * Não envia de verdade: o banco local tem as conexões reais da Evolution.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const php = (args: string[]) => execFileSync(PHP, ['tests-e2e/helpdesk-mcp-fixture.php', ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

let fx: { u: string; pass: string; email: string; contact: number };
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

const rpc = async (request: APIRequestContext, token: string, method: string, params: object = {}) => {
  const r = await request.post('/mcp', { headers: { 'X-Helpdesk-Token': token }, data: { jsonrpc: '2.0', id: 1, method, params } });
  expect(r.status()).toBe(200);
  return (await r.json()).result;
};
const call = (request: APIRequestContext, token: string, name: string, args: object) => rpc(request, token, 'tools/call', { name, arguments: args });

test('lista e lê a conversa, e sem a chave não envia', async ({ page, request }) => {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.email);
  await page.locator('input[name="password"]').fill(fx.pass);
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.locator('button[type="submit"]').click()]);
  await page.goto('/account');
  await expect(page.locator('#mcp-card')).toContainText('conversas de WhatsApp');
  await page.locator('#mcp-name').fill('E2E WhatsApp');
  await page.locator('#mcp-card button', { hasText: 'Criar token' }).click();
  const token = await page.locator('#mcp-token').inputValue();

  const tools = (await rpc(request, token, 'tools/list')).tools.map((t: { name: string }) => t.name);
  expect(tools).toEqual(expect.arrayContaining(['listar_conversas', 'ler_conversa']));
  expect(tools).not.toContain('enviar_whatsapp');

  const list = await call(request, token, 'listar_conversas', { texto: fx.u });
  expect(list.content[0].text).toContain(`Conversa ${fx.contact}: Contato MCP ${fx.u}`);
  expect(list.content[0].text).toContain('1 não lida(s)');

  const read = await call(request, token, 'ler_conversa', { id: fx.contact });
  expect(read.isError).toBe(false);
  expect(read.content[0].text).toContain('Preciso da segunda via do boleto');

  const send = await call(request, token, 'enviar_whatsapp', { id: fx.contact, texto: 'teste' });
  expect(send.isError).toBe(true);
  expect(send.content[0].text).toContain('Permitir alterações');

  // Ler pelo MCP não marca como lida: a conversa continua com 1 não lida.
  const again = await call(request, token, 'listar_conversas', { texto: fx.u, situacao: 'nao_lidas' });
  expect(again.content[0].text).toContain(`Conversa ${fx.contact}:`);
});
