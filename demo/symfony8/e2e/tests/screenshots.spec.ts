import { test, expect, type Page } from '@playwright/test';

/**
 * REQ-DEMO-013: README screenshots (PNG here, WebP after `make demo-screenshots`): the owner's board page right after
 * creating a link (shown once), and the public join page a visitor sees.
 */
const password = process.env.DEMO_PASSWORD ?? '';
const dir = process.env.SCREENSHOT_DIR ?? 'screenshots';

async function signIn(page: Page, user: string): Promise<void> {
  const form = page.getByTestId('login-form');
  await form.locator('input[name="_username"]').fill(user);
  await form.locator('input[name="_password"]').fill(password);
  await form.locator('button[type="submit"]').click();
}

test('screenshots', async ({ browser }) => {
  const owner = await (await browser.newContext({ viewport: { width: 1280, height: 1000 } })).newPage();
  await owner.goto('/login');
  await signIn(owner, 'alice');
  await owner.goto('/boards/saturday-ride');
  await owner.getByTestId('demo-issue').click();
  const url = (await owner.getByTestId('demo-new-link-url').textContent())?.trim() ?? '';
  await expect(owner.getByTestId('demo-new-link')).toBeVisible();
  // The one-time URL is masked: no live token in a committed image.
  await owner.screenshot({ path: `${dir}/owner-link.png`, fullPage: true, mask: [owner.getByTestId('demo-new-link-url')] });

  const visitor = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  await visitor.goto(new URL(url).pathname);
  await expect(visitor.getByTestId('join-link-kit-preview')).toBeVisible();
  await visitor.screenshot({ path: `${dir}/join-page.png`, fullPage: true });
});
