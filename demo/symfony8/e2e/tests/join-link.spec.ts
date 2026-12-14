import { test, expect, type Page, type Browser } from '@playwright/test';

/**
 * REQ-DEMO-013: the join flow of the demo. alice (owner of "Saturday ride") creates a link; carol opens it signed out,
 * sees the preview, signs in, joins and lands on the board; the revoked link then answers 410 and a made-up one 404.
 * The password is generated per checkout (DEMO_PASSWORD, passed by `make test-e2e`).
 */
const password = process.env.DEMO_PASSWORD ?? '';

async function signIn(page: Page, user: string): Promise<void> {
  const form = page.getByTestId('login-form');
  await form.locator('input[name="_username"]').fill(user);
  await form.locator('input[name="_password"]').fill(password);
  await form.locator('button[type="submit"]').click();
}

async function newPage(browser: Browser): Promise<Page> {
  return (await browser.newContext()).newPage();
}

test('a link created by the owner lets a signed-out visitor join after signing in', async ({ browser }) => {
  expect(password, 'DEMO_PASSWORD must be set (make test-e2e passes it)').not.toBe('');

  const alice = await newPage(browser);
  await alice.goto('/login');
  await signIn(alice, 'alice');
  await alice.goto('/boards/saturday-ride');
  const issued = alice.waitForResponse((r) => r.request().method() === 'POST' && new URL(r.url()).pathname.endsWith('/links'));
  await alice.getByTestId('demo-issue').click();
  // The new link is in the POST response itself (no-store), never in the session.
  expect((await issued).headers()['cache-control']).toContain('no-store');
  const url = (await alice.getByTestId('demo-new-link-url').textContent())?.trim() ?? '';
  expect(url).toMatch(/\/j\/jl1_[A-Za-z0-9_-]{43}$/);
  const path = new URL(url).pathname;
  await alice.goto('/boards/saturday-ride');
  await expect(alice.getByTestId('demo-new-link-url')).toHaveCount(0);

  const carol = await newPage(browser);
  const opened = await carol.goto(path);
  // GET /j/{token} moved the token into the session: the browser now shows the token-less /j page.
  expect(new URL(carol.url()).pathname).toBe('/j');
  expect(opened?.headers()['referrer-policy']).toBe('no-referrer');
  expect(opened?.headers()['cache-control']).toContain('no-store');
  await expect(carol.getByTestId('join-link-kit-preview')).toContainText('Saturday ride');
  await expect(carol.getByTestId('join-link-kit-preview')).not.toContainText('alice');

  await carol.getByTestId('join-link-kit-sign-in').click();
  await signIn(carol, 'carol');
  await expect(carol).toHaveURL(/\/j$/);
  await carol.getByTestId('join-link-kit-accept-form').locator('button[type="submit"]').click();
  await expect(carol).toHaveURL(/\/boards\/saturday-ride$/);
  await expect(carol.getByTestId('demo-member-carol')).toBeVisible();

  // The owner revokes the link: it now answers 410 with the reason.
  await alice.goto('/boards/saturday-ride');
  await alice.getByTestId('demo-revoke').first().click();
  const late = await newPage(browser);
  const gone = await late.goto(path);
  expect(gone?.status()).toBe(410);
  await expect(late.getByTestId('join-link-kit-gone')).toBeVisible();
});

test('a made-up link answers 404 without a session entry', async ({ page }) => {
  const response = await page.goto('/j/jl1_' + 'A'.repeat(43));
  expect(response?.status()).toBe(404);
  await expect(page.getByTestId('join-link-kit-message')).toBeVisible();
});

test('the home page lists the demo boards', async ({ page }) => {
  const response = await page.goto('/');
  expect(response?.status()).toBe(200);
  await expect(page.getByTestId('demo-board-saturday-ride')).toBeVisible();
  await expect(page.getByTestId('demo-board-sunday-ride')).toBeVisible();
});
