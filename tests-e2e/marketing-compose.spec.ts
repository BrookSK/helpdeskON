import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: tela "Nova publicação" do Marketing (change marketing-compositor-posts).
 * Marca Instagram (Feed + Story) e LinkedIn (Imagem), sobe uma imagem 2000×1000,
 * confere a pré-visualização e salva como rascunho: são criados 3 itens, cada um
 * com a imagem recortada no tamanho do seu formato. Rascunho não chama a Zernio.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/marketing-compose-fixture.php';

type Fixture = { userId: number; email: string; password: string; connId: number; ig: number; li: number; u: string };
type Item = { id: number; title: string; status: string; post_type: string; zernio_account_id: number; copy: string;
  attachments: { name: string; type: string; w: number | null; h: number | null }[] };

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

/** PNG 2000×1000 gerado no próprio navegador (metade azul, metade laranja). */
async function wideImage(page: Page): Promise<Buffer> {
  const dataUrl = await page.evaluate(() => {
    const c = document.createElement('canvas');
    c.width = 2000; c.height = 1000;
    const g = c.getContext('2d')!;
    g.fillStyle = '#1565c0'; g.fillRect(0, 0, 1000, 1000);
    g.fillStyle = '#ef6c00'; g.fillRect(1000, 0, 1000, 1000);
    return c.toDataURL('image/png');
  });
  return Buffer.from(dataUrl.split(',')[1], 'base64');
}

test('cria publicações em três formatos com a imagem ajustada a cada um', async ({ page }) => {
  await login(page);
  await page.goto('/marketing/compose?date=2099-03-10');
  await expect(page.locator('#cmp-when')).toHaveValue('2099-03-10T09:00');

  await page.locator('#cmp-title').fill('Post Dia do Cliente');
  await page.locator('#cmp-copy').fill('Obrigado a todos os nossos clientes!');

  const ig = page.locator(`[data-acc-card="${fx.ig}"]`);
  const li = page.locator(`[data-acc-card="${fx.li}"]`);
  await ig.click();
  await expect(ig.locator('input[data-fmt="feed"]')).toBeChecked();
  await ig.locator('label', { hasText: 'Story' }).click();
  await li.click();
  await expect(li.locator('input[data-fmt="image"]')).toBeChecked();

  await page.locator('#cmp-file').setInputFiles({ name: 'arte.png', mimeType: 'image/png', buffer: await wideImage(page) });
  await expect(page.locator('.cmp-thumb')).toHaveCount(1);
  await expect(page.locator('.cmp-thumb .meta')).toContainText('2000×1000');

  await expect(page.locator('#cmp-tabs button')).toHaveCount(3);
  await expect(page.locator('#cmp-summary')).toContainText('3 publicação(ões)');

  // Story: tela de celular, sem legenda (avisa), com opção de ajustar.
  await page.locator('#cmp-tabs button', { hasText: 'Story' }).click();
  await expect(page.locator('#cmp-stage .mk-phone')).toBeVisible();
  await expect(page.locator('#cmp-msgs')).toContainText('Story não mostra legenda');
  await expect(page.locator('#cmp-target-opts')).toContainText('1080×1920');

  // Ajustar enquadramento abre o editor de corte.
  await page.locator('#cmp-target-opts [data-crop]').click();
  await expect(page.locator('#cropModal')).toBeVisible();
  await page.locator('label[for="crop-fit"]').click();
  await expect(page.locator('#crop-fit')).toBeChecked();
  await page.screenshot({ path: 'tests-e2e/.artifacts/marketing-compose-crop.png' });
  await page.locator('#cropModal .modal-footer button').click();
  await expect(page.locator('#cropModal')).toBeHidden();

  // LinkedIn: card com a legenda.
  await page.locator('#cmp-tabs button', { hasText: 'Imagem' }).click();
  await expect(page.locator('#cmp-stage .mk-li')).toContainText('Obrigado a todos');
  await page.screenshot({ path: 'tests-e2e/.artifacts/marketing-compose.png', fullPage: true });

  await page.locator('#cmp-draft').click();
  await expect(page.locator('#save-foot')).toBeVisible({ timeout: 20_000 });
  await expect(page.locator('#save-title')).toHaveText('3 de 3 concluída(s)');

  const items: Item[] = JSON.parse(php(['items', JSON.stringify(fx)]));
  expect(items).toHaveLength(3);
  const by = (acc: number, type: string) => items.find((i) => i.zernio_account_id == acc && i.post_type === type)!;
  const feed = by(fx.ig, 'image'), story = by(fx.ig, 'story'), liImg = by(fx.li, 'image');
  for (const it of [feed, story, liImg]) {
    expect(it.status).toBe('rascunho');
    expect(it.copy).toBe('Obrigado a todos os nossos clientes!');
    expect(it.attachments).toHaveLength(1);
    expect(it.attachments[0].type).toBe('image/jpeg');
  }
  expect([feed.attachments[0].w, feed.attachments[0].h]).toEqual([1080, 1350]);
  expect([story.attachments[0].w, story.attachments[0].h]).toEqual([1080, 1920]);
  expect([liImg.attachments[0].w, liImg.attachments[0].h]).toEqual([1200, 627]);
  expect(story.title).toBe('Post Dia do Cliente · Instagram Story');
});

test('não deixa enviar com problema no formato', async ({ page }) => {
  await login(page);
  await page.goto('/marketing/compose');
  await page.locator('#cmp-title').fill('Sem mídia');
  await page.locator('#cmp-when').fill('2099-03-11T10:00');
  await page.locator(`[data-acc-card="${fx.ig}"]`).click();
  await expect(page.locator('#cmp-msgs')).toContainText('Feed precisa de uma mídia');
  let dialog = '';
  page.once('dialog', (d) => { dialog = d.message(); d.accept(); });
  await page.locator('#cmp-send').click();
  await expect.poll(() => dialog).toContain('Corrija antes de enviar');
  await expect(page.locator('#saveModal')).toBeHidden();
});
