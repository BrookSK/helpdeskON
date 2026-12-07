import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * E2E: quadro do CRM com coluna grande ("Novo Lead" com 1000+ cards, o caso que travava).
 *  - cada coluna abre com 50 cards e "Carregar mais" traz os próximos;
 *  - arrastar entre colunas grava a etapa, com a animação ligada;
 *  - o card fica EXATAMENTE onde foi solto, também depois de recarregar;
 *  - busca do quadro acha cards que não estavam carregados;
 *  - "Fechado" pede quem fechou; cancelar ou falha devolve o card.
 */

const PHP = process.env.PHP_BIN
  || (existsSync('C:\\php\\php.exe') ? 'C:\\php\\php.exe' : 'C:\\wamp64\\bin\\php\\php8.5.0\\php.exe');
const ROOT = path.resolve(__dirname, '..');
const FIXTURE = 'tests-e2e/crm-board-drag-fixture.php';
const PAGE = 50;

type Fx = {
  u: string; admin: { id: number; email: string; password: string; name: string };
  board: number; cols: Record<string, number>; card: number; cf: number[]; bulk: number;
};
type State = { column: string | null; outcome: string | null; novo_index: number | null; novo_first: number[]; contato: number[] };

function php(args: string[]): string {
  return execFileSync(PHP, [FIXTURE, ...args], { cwd: ROOT, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}
const state = (): State => JSON.parse(php(['state', JSON.stringify(fx)]));

let fx: Fx;

test.describe.configure({ mode: 'serial' });
test.beforeAll(() => { fx = JSON.parse(php(['setup'])); });
test.beforeEach(() => { php(['reset', JSON.stringify(fx)]); });
test.afterAll(() => { if (fx) php(['teardown', JSON.stringify(fx)]); });
test.use({ viewport: { width: 1366, height: 850 } });

async function login(page: Page) {
  await page.goto('/login');
  await page.locator('input[name="email"]').fill(fx.admin.email);
  await page.locator('input[name="password"]').fill(fx.admin.password);
  await Promise.all([page.waitForURL(u => !/login/.test(u.pathname)), page.locator('button[type="submit"]').click()]);
}
async function openBoard(page: Page) {
  await login(page);
  await page.goto(`/crm/board/${fx.board}`);
}

const list = (page: Page, col: string) => page.locator(`.crm-cards-list[data-column-id="${fx.cols[col]}"]`);
const cardsIn = (page: Page, col: string) => list(page, col).locator('.crm-card');
const badge = (page: Page, col: string) => page.locator(`.crm-column[data-column-id="${fx.cols[col]}"] .crm-col-count`);
const loadMore = (page: Page, col: string) => page.locator(`.crm-column[data-column-id="${fx.cols[col]}"] .crm-load-more`);
const cardById = (page: Page, id: number) => page.locator(`.crm-card[data-card-id="${id}"]`);
const domOrder = async (page: Page, col: string): Promise<number[]> =>
  (await cardsIn(page, col).evaluateAll(els => els.map(e => Number((e as HTMLElement).dataset.cardId))));
const moved = (page: Page) => page.waitForResponse(r => r.url().includes('crm/moveCard') && r.request().method() === 'POST');

/** Arrasta com o mouse (o gesto do usuário) até um ponto. */
async function dragTo(page: Page, id: number, x: number, y: number) {
  const from = await cardById(page, id).boundingBox();
  if (!from) throw new Error('card fora da tela');
  await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
  await page.mouse.down();
  await page.mouse.move(from.x + from.width / 2 + 15, from.y + from.height / 2 + 10, { steps: 5 });
  await page.mouse.move(x, y, { steps: 25 });
  await page.mouse.up();
}
async function dragToColumn(page: Page, id: number, col: string) {
  const to = await list(page, col).boundingBox();
  if (!to) throw new Error('coluna fora da tela');
  await dragTo(page, id, to.x + to.width / 2, to.y + 30);
}

test('cada coluna abre com 50 cards e "Carregar mais" traz os próximos', async ({ page }) => {
  await openBoard(page);
  await expect(badge(page, 'Novo Lead')).toHaveText(String(fx.bulk + 1)); // total real, não só os da tela
  await expect(cardsIn(page, 'Novo Lead')).toHaveCount(PAGE);
  await expect(loadMore(page, 'Novo Lead')).toBeVisible();
  await expect(loadMore(page, 'Novo Lead')).toContainText(`(${fx.bulk + 1 - PAGE})`);
  await expect(loadMore(page, 'Contato Feito')).toBeHidden(); // só 3 cards

  const first = await domOrder(page, 'Novo Lead');
  await loadMore(page, 'Novo Lead').click();
  await expect(cardsIn(page, 'Novo Lead')).toHaveCount(PAGE * 2);
  await expect(loadMore(page, 'Novo Lead')).toContainText(`(${fx.bulk + 1 - PAGE * 2})`);
  const after = await domOrder(page, 'Novo Lead');
  expect(after.slice(0, PAGE)).toEqual(first);             // a página nova entra no fim
  expect(new Set(after).size).toBe(after.length);           // sem repetir card
  expect(after[0]).toBe(fx.card);
});

test('arrastar entre colunas grava a etapa, com a animação ligada e sem travar', async ({ page }) => {
  await openBoard(page);
  const animation = await page.evaluate(() => {
    const el = document.querySelector('.crm-cards-list') as any;
    const key = Object.keys(el).find(k => k.startsWith('Sortable'));
    return key ? el[key].options.animation : null;
  });
  expect(animation, 'a animação do arraste continua (orienta o gestor)').toBeGreaterThan(0);

  const started = Date.now();
  const saved = moved(page);
  await dragToColumn(page, fx.card, 'Contato Feito');
  expect((await (await saved).json()).success).toBe(true);
  expect(Date.now() - started).toBeLessThan(10_000);

  await expect(list(page, 'Contato Feito').locator(`.crm-card[data-card-id="${fx.card}"]`)).toHaveCount(1);
  await expect(badge(page, 'Novo Lead')).toHaveText(String(fx.bulk));
  await expect(badge(page, 'Contato Feito')).toHaveText('4');
  const s = state();
  expect(s.column).toBe('Contato Feito');
  expect(s.outcome).toBe('open');
});

test('o card fica exatamente onde foi solto, também depois de recarregar', async ({ page }) => {
  await openBoard(page);
  // Solta o lead ENTRE os cards de "Contato Feito" (sobre o 2º card)
  const target = await cardById(page, fx.cf[1]).boundingBox();
  if (!target) throw new Error('CF2 fora da tela');
  const saved = moved(page);
  await dragTo(page, fx.card, target.x + target.width / 2, target.y + 5);
  await saved;

  const seen = await domOrder(page, 'Contato Feito');
  expect(seen).toContain(fx.card);
  expect(seen.indexOf(fx.card), 'entrou entre os cards, não no fim').toBeLessThan(3);
  expect(state().contato, 'gravado na mesma ordem que o gestor vê').toEqual(seen);

  await page.reload();
  expect(await domOrder(page, 'Contato Feito'), 'recarregar não reposiciona nada').toEqual(seen);

  // Reordenar dentro da mesma coluna: leva o lead para o fim de "Contato Feito"
  const last = await cardById(page, seen[seen.length - 1] === fx.card ? seen[seen.length - 2] : seen[seen.length - 1]).boundingBox();
  if (!last) throw new Error('último card fora da tela');
  const saved2 = moved(page);
  await dragTo(page, fx.card, last.x + last.width / 2, last.y + last.height - 3);
  await saved2;
  const seen2 = await domOrder(page, 'Contato Feito');
  expect(state().contato).toEqual(seen2);
  await page.reload();
  expect(await domOrder(page, 'Contato Feito')).toEqual(seen2);
  // Os outros mantêm a ordem relativa entre si
  expect(seen2.filter(id => id !== fx.card)).toEqual(fx.cf);
});

test('reordenar dentro da coluna grande não mexe nos outros cards', async ({ page }) => {
  await openBoard(page);
  const before = await domOrder(page, 'Novo Lead');
  const third = await cardById(page, before[3]).boundingBox();
  if (!third) throw new Error('card fora da tela');
  const saved = moved(page);
  await dragTo(page, fx.card, third.x + third.width / 2, third.y + third.height - 3);
  await saved;
  const seen = await domOrder(page, 'Novo Lead');
  expect(seen.indexOf(fx.card)).toBeGreaterThan(0);
  expect(seen.filter(id => id !== fx.card)).toEqual(before.filter(id => id !== fx.card));
  expect(state().novo_first).toEqual(seen.slice(0, 6));
  await page.reload();
  expect((await domOrder(page, 'Novo Lead')).slice(0, 6)).toEqual(seen.slice(0, 6));
});

test('a busca do quadro acha card que não estava carregado', async ({ page }) => {
  await openBoard(page);
  const name = `E2E Volume 900 ${fx.u}`;
  await expect(page.getByText(name, { exact: true })).toHaveCount(0); // não está nos 50 primeiros
  await page.locator('#board-search').fill(name);
  await expect(cardsIn(page, 'Novo Lead')).toHaveCount(1);
  await expect(cardsIn(page, 'Novo Lead').first()).toContainText(name);
  await expect(badge(page, 'Novo Lead')).toHaveText('1');
  await expect(page.locator('#board-filter-count')).toContainText('1 card');
  await page.locator('#board-search').fill('');
  await expect(cardsIn(page, 'Novo Lead')).toHaveCount(PAGE);
  await expect(badge(page, 'Novo Lead')).toHaveText(String(fx.bulk + 1));
});

test('arrastar para "Fechado" pede quem fechou; confirmar grava como convertido', async ({ page }) => {
  await openBoard(page);
  const asked = moved(page);
  await dragToColumn(page, fx.card, 'Fechado');
  await asked;
  await expect(page.locator('#moveClosedByModal')).toBeVisible();
  expect(state().column, 'sem quem fechou, nada é gravado').toBe('Novo Lead');

  await page.locator('#move-closed-by').selectOption(String(fx.admin.id));
  const saved = page.waitForResponse(r => r.url().includes('crm/moveCard') && (r.request().postData() || '').includes('closed_by'));
  await page.locator('#moveClosedByModal').getByRole('button', { name: 'Confirmar' }).click();
  await saved;
  await expect(page.locator('#moveClosedByModal')).toBeHidden();
  const s = state();
  expect([s.column, s.outcome]).toEqual(['Fechado', 'converted']);
  await expect(badge(page, 'Fechado')).toHaveText('1');
});

test('cancelar o "quem fechou" devolve o card para a coluna de origem', async ({ page }) => {
  await openBoard(page);
  const asked = moved(page);
  await dragToColumn(page, fx.card, 'Fechado');
  await asked;
  await page.locator('#moveClosedByModal').getByRole('button', { name: 'Cancelar' }).click();
  await expect(page.locator('#moveClosedByModal')).toBeHidden();
  await expect(list(page, 'Novo Lead').locator(`.crm-card[data-card-id="${fx.card}"]`)).toHaveCount(1);
  await expect(badge(page, 'Fechado')).toHaveText('0');
  await expect(badge(page, 'Novo Lead')).toHaveText(String(fx.bulk + 1));
  expect(state().column).toBe('Novo Lead');
});

test('falha ao gravar devolve o card e avisa', async ({ page }) => {
  await openBoard(page);
  await page.route('**/crm/moveCard', r => r.fulfill({ status: 500, contentType: 'text/html', body: '<h1>erro</h1>' }));
  const dialog = page.waitForEvent('dialog');
  await dragToColumn(page, fx.card, 'Contato Feito');
  const d = await dialog;
  expect(d.message()).toContain('Não foi possível mover o card');
  await d.accept();
  await expect(list(page, 'Novo Lead').locator(`.crm-card[data-card-id="${fx.card}"]`)).toHaveCount(1);
  await expect(badge(page, 'Contato Feito')).toHaveText('3');
  expect(state().column).toBe('Novo Lead');
});
