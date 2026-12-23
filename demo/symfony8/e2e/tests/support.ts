import { expect, type Browser, type BrowserContext, type ConsoleMessage, type Frame, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * Helpers of the ArtifactKit demo suite. The demo users and their password are made at runtime (DEMO_PASSWORD, from
 * the demo's .env); every test publishes its own artifacts with a unique title, so the three engines can run at the
 * same time against one demo.
 */
export const password = process.env.DEMO_PASSWORD ?? '';

/** Content path of the kit (route_prefix /artifacts). */
export const CONTENT_PATH = '/artifacts/r/';

/** A unique title. */
export function title(base: string, browserName: string): string {
  return `${base} ${browserName} ${Date.now().toString(36)}${Math.floor(Math.random() * 1e6).toString(36)}`;
}

/** The bytes of a fixture of e2e/fixtures. */
export function fixture(name: string): Buffer {
  return readFileSync(resolve(__dirname, '..', 'fixtures', name));
}

const TYPES: Record<string, string> = { html: 'text/html', svg: 'image/svg+xml', md: 'text/markdown' };

/** Console errors of a page, minus the expected ones (CSP and sandbox reports of the hostile pages). */
export class ConsoleWatch {
  readonly errors: string[] = [];

  constructor(page: Page, private readonly expectedPattern: RegExp | null = null) {
    page.on('console', (message: ConsoleMessage) => {
      if (message.type() !== 'error') {
        return;
      }
      const text = message.text();
      if (EXPECTED_ALWAYS.test(text) || (this.expectedPattern !== null && this.expectedPattern.test(text))) {
        return;
      }
      this.errors.push(`${message.location().url}: ${text}`);
    });
    page.on('pageerror', (error) => {
      if (EXPECTED_ALWAYS.test(error.message) || (this.expectedPattern !== null && this.expectedPattern.test(error.message))) {
        return;
      }
      this.errors.push(`pageerror: ${error.message}`);
    });
  }

  /** No unexpected console error. */
  expectClean(): void {
    expect(this.errors, 'unexpected console errors').toEqual([]);
  }
}

/**
 * The one CSP report every content answer gives (contract 4.3): `webrtc 'block'` is in the policy on purpose, and no
 * browser knows it yet, so each one reports an unknown directive.
 */
export const EXPECTED_ALWAYS = new RegExp(
  [
    /Content[ -]Security[ -]Policy.*webrtc|webrtc.*Content[ -]Security[ -]Policy|directive .?webrtc/.source,
    // Dev stack only (REQ-DEMO-001): WebKit reports the hot-reload Mercure stream closed by a navigation.
    /\.well-known\/mercure.*access control checks/.source,
  ].join('|'),
  'i',
);

/**
 * The console texts browsers print for what the content policy and the sandbox block (contract 4.3): these are the
 * expected CSP reports of a hostile page, and of nothing else.
 */
export const EXPECTED_BLOCKS =
  /Content[ -]Security[ -]Policy|CSP|sandbox|Blocked|blocked|Refused|refused|SecurityError|Unsafe attempt|not allowed|insecure|denied|Failed to load resource|access control|Cannot load|Not allowed|cross-origin|Load failed|NetworkError|WebSocket|ERR_BLOCKED|Security Error|may not load data|allow-same-origin|allow-popups|allow-forms|allow-top-navigation/;

/** Signs in on the demo login form. */
export async function signIn(page: Page, user: string): Promise<void> {
  // The page's scripts (UiKit, FormKit) may still enhance the fields after "domcontentloaded" on a slow runner
  // (seen in WebKit on CI): wait for "load", check the values before submitting, and try a second time only when
  // the first submit came back to the form. A successful sign-in answers with a redirect: wait for that navigation
  // to land instead of opening the form again while it is still in flight ("interrupted by another navigation").
  for (let attempt = 1; ; attempt++) {
    await page.goto('/login', { waitUntil: 'load' });
    const form = page.getByTestId('login-form');
    const name = form.locator('input[name="_username"]');
    const secret = form.locator('input[name="_password"]');
    await name.fill(user);
    await secret.fill(password);
    await expect(name).toHaveValue(user);
    await expect(secret).toHaveValue(password);
    const [posted] = await Promise.all([
      page.waitForResponse((r) => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login'),
      form.locator('button[type="submit"]').click(),
    ]);
    if (posted.status() >= 300 && posted.status() < 400) {
      await page.waitForURL((url) => url.pathname !== '/login');
      break;
    }
    await page.waitForLoadState('load');
    if (attempt >= 2) {
      break;
    }
  }
  await expect(page).not.toHaveURL(/\/login/);
}

/** A new browser context signed in as `user`. */
export async function person(browser: Browser, user: string): Promise<{ context: BrowserContext; page: Page }> {
  const context = await browser.newContext();
  const page = await context.newPage();
  await signIn(page, user);
  return { context, page };
}

/** Publishes a new artifact through the kit's publish page; returns the viewer path. */
export async function publish(page: Page, scope: string, name: string, file: string): Promise<string> {
  await page.goto(`/artifacts/s/${scope}/new`);
  await page.locator('input[name="artifact_kit_publish[title]"]').fill(name);
  await page.locator('input[name="artifact_kit_publish[file]"]').setInputFiles({
    name: file,
    mimeType: TYPES[file.split('.').pop() ?? 'html'] ?? 'text/plain',
    buffer: fixture(file),
  });
  await page.locator('form[name="artifact_kit_publish"] button[type="submit"]').click();
  await page.waitForURL(new RegExp(`/artifacts/s/${scope}/a/[0-9a-f-]{36}$`));
  return new URL(page.url()).pathname;
}

/** Opens the viewer as a document (the browser sends Sec-Fetch-Dest: document) and returns the content frame. */
export async function openViewer(page: Page, path: string): Promise<Frame> {
  await page.goto(path);
  return contentFrame(page);
}

/** The content frame of the viewer page, once its content has loaded. */
export async function contentFrame(page: Page, selector = '[data-testid="artifact-kit-iframe"]'): Promise<Frame> {
  const iframe = page.locator(selector);
  await expect(iframe).toHaveAttribute('src', new RegExp(CONTENT_PATH));
  const handle = await iframe.elementHandle();
  const frame = await handle?.contentFrame();
  if (!frame) {
    throw new Error('no content frame');
  }
  await frame.waitForLoadState('load');
  return frame;
}
