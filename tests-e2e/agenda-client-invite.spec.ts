import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: reunião com cliente escolhido pelo CRM. O formulário mostra o e-mail e o telefone do
 * cadastro, grava os dois e diz quem não recebeu. Os envios ficam desligados no servidor de teste.
 */
const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const php = (...args: string[]) => execFileSync(PHP, ['tests-e2e/agenda-client-invite-fixture.php', ...args], { cwd: path.resolve(__dirname, '..') }).toString();

let fx: any;
test.beforeAll(() => { fx = JSON.parse(php('setup')); });
test.afterAll(() => { if (fx) php('teardown', JSON.stringify(fx)); });

async function open(page: Page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', fx.email);
  await page.fill('input[name="password"]', fx.password);
  await Promise.all([page.waitForURL((u) => !u.pathname.endsWith('/login')), page.click('button[type="submit"]')]);
  await page.goto('/agenda');
  await page.getByRole('button', { name: 'Nova reunião' }).click();
  await page.fill('#mt-title', `Diagnóstico ${fx.u}`);
  const d = new Date(Date.now() + 864e5);
  await page.fill('#mt-meeting-at', `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}T10:00`);
}

test('lead do CRM leva e-mail e telefone do cadastro, inclusive o segundo cliente', async ({ page }) => {
  await open(page);
  await page.locator('#mt-client').selectOption(String(fx.empty));
  await expect(page.locator('.mt-client-chip-missing')).toHaveText('(sem e-mail e sem telefone)');
  await page.fill('#mt-client-email', `digitado_${fx.u}@example.test`);
  await page.locator('#mt-client-email').blur();
  await expect(page.locator('.mt-client-chip-missing')).toHaveText('(sem telefone)');

  await page.locator('#mt-client').selectOption(String(fx.full));
  await expect(page.locator('.mt-client-chip').nth(1)).toContainText(`Frederico — ${fx.u}`);
  await expect(page.locator('.mt-client-chip').nth(1)).toContainText(`fred_${fx.u}@example.test`);
  await expect(page.locator('#mt-client-email')).toHaveValue(`digitado_${fx.u}@example.test`);

  const dialogs: string[] = [];
  page.on('dialog', (dlg) => { dialogs.push(dlg.message()); void dlg.accept(); });
  await page.evaluate(() => (window as any).saveMeeting());
  await expect.poll(() => dialogs.length).toBe(1);
  expect(dialogs[0]).toContain('Reunião salva, mas o convite não chegou a todos');
  expect(dialogs[0]).toContain('cliente sem telefone cadastrado');
  expect(dialogs[0]).toContain('envio desligado no ambiente de teste');

  const saved = JSON.parse(php('meeting', JSON.stringify(fx)));
  expect(saved.meeting.client_email).toBe(`digitado_${fx.u}@example.test`);
  expect(saved.clients.map((c: any) => [c.email, c.phone])).toEqual([
    [`digitado_${fx.u}@example.test`, null],
    [`fred_${fx.u}@example.test`, '11988887777'],
  ]);
});

test('tirar o cliente principal não deixa o e-mail dele para o próximo', async ({ page }) => {
  await open(page);
  await page.locator('#mt-client').selectOption(String(fx.full));
  await expect(page.locator('#mt-client-email')).toHaveValue(`fred_${fx.u}@example.test`);
  await page.locator('#mt-client').selectOption(String(fx.empty));
  await page.locator('.mt-client-chip button').first().click();
  await expect(page.locator('.mt-client-chip')).toHaveCount(1);
  await expect(page.locator('#mt-client-email')).toHaveValue('');
});
