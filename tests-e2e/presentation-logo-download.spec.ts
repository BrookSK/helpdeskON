import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync, statSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: na edição da apresentação, cada cliente com logo tem o botão "Baixar" ao lado
 * de "Enviar logo", e o arquivo baixado é a própria imagem.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/presentation-logo-download-fixture.php';

type Fx = { u: string; user: { id: number; email: string; password: string }; presentation: number; logo: string };
const php = (args: string[]) => execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

let fx: Fx;
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });
test.use({ viewport: { width: 1366, height: 900 } });

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.user.email);
  await page.locator('input[name="password"]').fill(fx.user.password);
  await Promise.all([page.waitForURL(u => !/login/.test(u.pathname)), page.locator('button[type="submit"]').click()]);
}

test('cliente com logo tem "Baixar" e o download é a imagem', async ({ page }) => {
  await login(page);
  await page.goto(`/presentation/edit/${fx.presentation}`);
  await page.locator('.sec-head', { hasText: `Clientes ${fx.u}` }).click();

  const rows = page.locator('.item-row');
  await expect(rows).toHaveCount(2);
  const withLogo = rows.nth(0);
  const withoutLogo = rows.nth(1);

  // "Enviar logo" continua nos dois; "Baixar" só onde há logo
  await expect(withLogo.getByText('Enviar logo')).toBeVisible();
  await expect(withoutLogo.getByText('Enviar logo')).toBeVisible();
  await expect(withoutLogo.locator('.logo-download')).toHaveCount(0);

  const link = withLogo.locator('.logo-download');
  await expect(link).toBeVisible();
  await expect(link).toHaveAttribute('download', 'brooks.jpg');

  const [download] = await Promise.all([page.waitForEvent('download'), link.click()]);
  expect(download.suggestedFilename()).toBe('brooks.jpg');
  const saved = await download.path();
  expect(statSync(saved!).size, 'arquivo baixado igual ao da logo').toBe(statSync(path.join(ROOT, 'public', fx.logo)).size);
});
