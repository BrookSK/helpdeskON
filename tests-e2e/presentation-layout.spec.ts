import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: a apresentação pública segue o layout do modelo apresentacao-on-solutions.html
 * (capa escura, coluna central de 840px, cartões, painéis, faixa de indicadores,
 * clientes, etapas e chamada final), com o conteúdo e a ordem dos blocos do editor.
 */
const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/presentation-layout-fixture.php';
type Fx = { u: string; user: { id: number; email: string; password: string }; presentation: number };
const php = (args: string[]) => execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

let fx: Fx;
test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.user.email);
  await page.locator('input[name="password"]').fill(fx.user.password);
  await Promise.all([page.waitForURL(u => !/login/.test(u.pathname)), page.locator('button[type="submit"]').click()]);
}

test('desktop: estrutura do modelo com os blocos do editor', async ({ page }, testInfo) => {
  const errors: string[] = [];
  page.on('pageerror', e => errors.push(e.message));
  await page.setViewportSize({ width: 1366, height: 900 });
  await login(page);
  await page.goto(`/presentation/preview/${fx.presentation}`);

  // Capa
  const hero = page.locator('header.hero');
  await expect(hero.locator('.brand h1')).toHaveText('ON Solutions');
  await expect(hero.locator('.badge')).toHaveText('Apresentação comercial');
  await expect(hero.locator('.lead')).toContainText('Estratégia e tecnologia aplicadas a resultados.');
  await expect(hero.locator('.desc')).toContainText('Consultoria estratégica comercial');
  await expect(hero.locator('.index a')).toHaveText(['01Quem somos', '02O que fazemos', '03Clientes', '04Como fazemos']);

  // Coluna central de 840px
  const width = await page.locator('main .container').first().evaluate(el => getComputedStyle(el).maxWidth);
  expect(width).toBe('840px');

  // Quem somos: texto + vídeo lado a lado, 3 cartões numerados, nota em pílula
  const quem = page.locator('section.sec', { has: page.locator('h2', { hasText: 'Quem somos' }) });
  await expect(quem.locator('.qs-top .qs-lead')).toContainText('A ON Solutions Brasil atua');
  await expect(quem.locator('.qs-top .video')).toBeVisible();
  await expect(quem.locator('.pillars .pillar')).toHaveCount(3);
  await expect(quem.locator('.pillar-n')).toHaveText(['01', '02', '03']);
  await expect(quem.locator('.qs-note')).toContainText('Atendemos clientes nacionais e internacionais.');
  const box = async (sel: string) => (await quem.locator(sel).first().boundingBox())!;
  expect(Math.abs((await box('.qs-lead')).y - (await box('.qs-video')).y)).toBeLessThan(160);
  expect((await box('.qs-video')).x).toBeGreaterThan((await box('.qs-lead')).x + 200);

  // Indicadores: faixa com 3 números
  await expect(page.locator('.stats .stat')).toHaveCount(3);
  await expect(page.locator('.stats .stat b')).toHaveText(['+100', '+50', '99%']);

  // O que fazemos: 15 itens em dois painéis (claro e escuro) com o "+"
  const fazemos = page.locator('section.sec', { has: page.locator('h2', { hasText: 'O que fazemos' }) });
  await expect(fazemos.locator('.tagline')).toHaveText('Estratégia e tecnologia, lado a lado.');
  await expect(fazemos.locator('.panel--light .item')).toHaveCount(8);
  await expect(fazemos.locator('.panel--dark .item')).toHaveCount(7);
  await expect(fazemos.locator('.plus')).toBeVisible();
  await expect(fazemos.locator('.panel--light .item h4').first()).toHaveText('Diagnóstico e plano estratégico');

  // Clientes: 4 por linha, resultados separados, card de total
  const clientes = page.locator('section.sec', { has: page.locator('h2', { hasText: 'Clientes' }) });
  await expect(clientes.locator('.client')).toHaveCount(8);
  await expect(clientes.locator('.client--total b')).toHaveText('50+');
  const brooks = clientes.locator('.client', { hasText: 'Brooks Construtora' });
  await expect(brooks.locator('.metrics span')).toHaveText(['+71% público', '+230% faturamento', '12 meses']);
  await expect(brooks.locator('.logo img')).toHaveAttribute('src', /brooks\.jpg/);
  const tops = await clientes.locator('.client').evaluateAll(els => els.slice(0, 4).map(e => Math.round(e.getBoundingClientRect().top)));
  expect(new Set(tops).size).toBe(1);

  // Como fazemos: 1º bloco linha do tempo, 2º índice em duas colunas
  await expect(page.locator('ol.steps .step')).toHaveCount(4);
  await expect(page.locator('ol.steps .step-dot b')).toHaveText(['01', '02', '03', '04']);
  await expect(page.locator('ol.tech .tech-item')).toHaveCount(4);

  // Chamada final e rodapé
  const cta = page.locator('section.cta');
  await expect(cta.locator('h2')).toHaveText('Vamos conversar?');
  await expect(cta.locator('.cta-sub')).toContainText('agendar sua reunião');
  await expect(cta.locator('a.btn')).toHaveAttribute('href', 'https://exemplo.test/agenda');
  await expect(cta.locator('.contacts')).toContainText('contato@exemplo.test');
  await expect(page.locator('footer strong')).toHaveText('ON Solutions');

  // Seção oculta aparece esmaecida só na pré-visualização
  await expect(page.locator('[data-hidden]', { hasText: `Seção oculta ${fx.u}` })).toHaveCount(1);

  expect(errors).toEqual([]);
  await page.screenshot({ path: testInfo.outputPath('apresentacao-desktop.png'), fullPage: true });
});

test('celular: tudo em uma coluna, sem rolagem lateral', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await page.goto(`/presentation/preview/${fx.presentation}`);
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(1);
  await expect(page.locator('.plus')).toBeHidden();
  const cols = await page.locator('.pillars').first().evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length);
  expect(cols).toBe(1);
  const panels = page.locator('.sides .panel');
  const [a, b] = [await panels.nth(0).boundingBox(), await panels.nth(1).boundingBox()];
  expect(b!.y).toBeGreaterThan(a!.y + a!.height - 1);
  await page.screenshot({ path: testInfo.outputPath('apresentacao-celular.png'), fullPage: true });
});
