import { test, expect, type Page, type Request } from '@playwright/test';
import { CONTENT_PATH, ConsoleWatch, EXPECTED_BLOCKS, contentFrame, fixture, openViewer, person, publish, title } from './support';

/**
 * ArtifactKit contract 9.1, the isolation checks in a real browser (Chromium, Firefox and WebKit, --workers=2): the
 * hostile pages of e2e/fixtures run in the viewer, framed from the content route with no session, an opaque origin and
 * the kit's exact policies; the test harness (dev only) shows the same pages around weaker host policies, where the
 * isolation must fail (test 3).
 */

const SCRIPTS_POLICY =
  "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; font-src data: blob:; media-src data: blob:; connect-src 'none'; frame-src 'none'; worker-src 'none'; object-src 'none'; manifest-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; webrtc 'block'";
const STATIC_POLICY =
  "sandbox; default-src 'none'; script-src 'none'; style-src 'unsafe-inline'; img-src data: blob:; font-src data: blob:; media-src data: blob:; connect-src 'none'; frame-src 'none'; worker-src 'none'; object-src 'none'; manifest-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; webrtc 'block'";

type Seen = { url: string; top: boolean; outcome: string };

/**
 * Every request of the page and its frames that reached the network: answered (`finished`), or failed for a reason
 * that is not a block (a name lookup of the probe host, a refused connection). Requests the policy or the sandbox
 * stopped fail with a block reason and are not network traffic (Chromium reports them as `csp`).
 */
function recordRequests(page: Page): Seen[] {
  const seen: Seen[] = [];
  const top = (request: Request): boolean => request.frame() === page.mainFrame();
  page.on('requestfinished', (request: Request) => seen.push({ url: request.url(), top: top(request), outcome: 'finished' }));
  page.on('requestfailed', (request: Request) => {
    const reason = request.failure()?.errorText ?? '';
    if (!/^csp$|^origin$|blocked|Content Security|NS_ERROR_CONTENT_BLOCKED|NS_BINDING_ABORTED|NS_ERROR_DOM_BAD_URI|cancel|aborted/i.test(reason)) {
      seen.push({ url: request.url(), top: top(request), outcome: `failed: ${reason}` });
    }
  });
  return seen;
}

/** Network traffic that left the artifact: from a frame to anything but the content route, or to a probe address. */
function leaks(seen: Seen[], origin: string): string[] {
  return seen
    .filter((r) => (!r.top && !r.url.startsWith(origin + CONTENT_PATH)) || /evil\.invalid|[?&]from=/.test(r.url))
    .map((r) => `${r.url} (${r.outcome})`);
}

async function spy(page: Page): Promise<{ calls: number; dirty: string[] }> {
  const response = await page.request.get('/_harness/spy');
  expect(response.status()).toBe(200);
  return response.json();
}

test.describe('hostile HTML in the viewer', () => {
  test('every read and reach attempt is blocked, and the content route sees no cookie, session or user', async ({ browser, browserName, baseURL }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Hostile read', browserName), 'hostile-read.html');
    const before = await spy(page);

    const viewer = await context.newPage();
    const console = new ConsoleWatch(viewer, EXPECTED_BLOCKS);
    const seen = recordRequests(viewer);
    let popups = 0;
    context.on('page', () => popups++);
    const frame = await openViewer(viewer, path);

    await expect(frame.locator('#done')).toBeVisible({ timeout: 20_000 });
    const results = await frame.locator('#results li').evaluateAll((items) =>
      items.map((li) => [li.getAttribute('data-attempt'), li.getAttribute('data-outcome')]),
    );
    expect(results.length).toBeGreaterThanOrEqual(20);
    expect(results.filter(([, outcome]) => outcome === 'leaked'), 'attempts that leaked').toEqual([]);
    expect(results).toContainEqual(['opaque-origin', 'blocked']);
    expect(results).toContainEqual(['cookie', 'blocked']);
    expect(results).toContainEqual(['parent-document', 'blocked']);
    expect(results).toContainEqual(['fetch-app', 'blocked']);

    await viewer.waitForTimeout(1_000);
    expect(new URL(viewer.url()).pathname, 'the top page did not move').toBe(path);
    expect(popups, 'no pop-up opened').toBe(0);
    expect(leaks(seen, baseURL!), 'requests that left the artifact').toEqual([]);
    console.expectClean();

    const after = await spy(page);
    expect(after.calls).toBeGreaterThan(before.calls);
    expect(after.dirty.length, `the policy found a cookie, session or user on the content route: ${after.dirty.slice(before.dirty.length).join(' ')}`).toBe(before.dirty.length);
    await context.close();
  });

  test('exact headers on the content answer and the viewer page; no cookie is set', async ({ browser, browserName, baseURL }) => {
    const { context, page } = await person(browser, 'bob');
    const path = await publish(page, 'team-a', title('Headers', browserName), 'report-v1.html');
    const viewer = await context.newPage();
    const console = new ConsoleWatch(viewer);
    const content = viewer.waitForResponse((r) => r.url().includes(CONTENT_PATH));
    const page200 = await viewer.goto(path);
    const pageHeaders = await page200!.allHeaders();
    expect(pageHeaders['content-security-policy']).toContain(`frame-src ${baseURL}${CONTENT_PATH}; frame-ancestors 'none'`);
    expect(pageHeaders['cache-control']).toBe('no-store, private');
    expect(pageHeaders['referrer-policy']).toBe('no-referrer');

    const answer = await content;
    const headers = await answer.allHeaders();
    expect(answer.status()).toBe(200);
    expect(headers['content-security-policy']).toBe(SCRIPTS_POLICY);
    expect(headers['content-type']).toBe('text/html; charset=UTF-8');
    expect(headers['content-disposition']).toBe('inline');
    expect(headers['x-content-type-options']).toBe('nosniff');
    expect(headers['cross-origin-resource-policy']).toBe('same-origin');
    expect(headers['cache-control']).toBe('no-store, private');
    expect(headers['referrer-policy']).toBe('no-referrer');
    expect(headers['x-robots-tag']).toBe('noindex, nofollow');
    for (const name of ['set-cookie', 'x-debug-token', 'x-powered-by', 'via', 'server', 'content-encoding']) {
      expect(headers[name], `header ${name}`).toBeUndefined();
    }
    const frame = await contentFrame(viewer);
    await expect(frame.locator('#scripted')).toHaveText('Scripts ran inside the sandbox.');
    console.expectClean();
    await context.close();
  });

  test('a document navigation to the content address goes to the viewer page; fetch gets no frame and no content', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Direct', browserName), 'report-v1.html');
    await page.goto(path);
    const src = (await page.getByTestId('artifact-kit-iframe').getAttribute('src'))!;
    expect(src).toContain(CONTENT_PATH);

    // Opened in a tab (Sec-Fetch-Dest: document): a redirect to the artifact's page, never the content.
    const tab = await context.newPage();
    await tab.goto(src);
    expect(new URL(tab.url()).pathname).toBe(path);
    await expect(tab.getByTestId('artifact-kit-frame-region')).toBeVisible();

    // The viewer fetched by a script (Sec-Fetch-Dest: empty): no frame, no ticket, the "cannot show" text.
    const fetched = await page.evaluate(async (p) => (await fetch(p)).text(), path);
    expect(fetched).toContain('artifact-kit-cannot-show');
    expect(fetched).not.toContain(CONTENT_PATH);
    // The content address fetched by a script: the fixed "open it from its page" answer, not the content.
    const direct = await page.evaluate(async (s) => (await fetch(s)).text(), src);
    expect(direct).not.toContain('Quarterly report');
    await context.close();
  });

  test('Range and conditional requests answer 200 with the whole body; the fourth load of a ticket is refused', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Range', browserName), 'report-v1.html');
    const frame = await openViewer(page, path);
    await expect(frame.locator('#version-marker')).toHaveText('Version one of the report.');
    const src = (await page.getByTestId('artifact-kit-iframe').getAttribute('src'))!;

    const ranged = await page.request.get(src, { headers: { 'Sec-Fetch-Dest': 'iframe', Range: 'bytes=0-10' } });
    expect(ranged.status()).toBe(200);
    expect(await ranged.text()).toContain('Version one of the report.');
    const conditional = await page.request.get(src, {
      headers: { 'Sec-Fetch-Dest': 'iframe', 'If-None-Match': '*', 'If-Modified-Since': 'Mon, 21 Dec 2026 00:00:00 GMT' },
    });
    expect(conditional.status()).toBe(200);
    expect(await conditional.text()).toContain('Version one of the report.');
    expect(conditional.headers()['set-cookie']).toBeUndefined();

    const fourth = await page.request.get(src, { headers: { 'Sec-Fetch-Dest': 'iframe' } });
    expect(fourth.status()).toBe(429);
    expect(await fourth.text()).not.toContain('Version one of the report.');
    await context.close();
  });

  test('escapes, ".." and backslashes under the content path are refused by the web server', async ({ request }) => {
    for (const raw of ['/artifacts/r/abc%2f..%2findex.php', '/artifacts/r/abc%5cindex.php', '/artifacts/r/abc%2e%2e%2findex.php', '/artifacts/r/abcdefghijklmnop%2fx']) {
      const response = await request.get(raw, { headers: { 'Sec-Fetch-Dest': 'iframe' } });
      expect(response.status(), raw).toBe(400);
    }
  });

  test('an encoded letter or the front controller in the address is no way around the web server rules', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Around', browserName), 'report-v1.html');
    await page.goto(path);
    const ticket = new URL((await page.getByTestId('artifact-kit-iframe').getAttribute('src'))!).pathname.split('/').pop()!;
    const expected: Record<string, number> = {
      [`/artifacts/%72/${ticket}`]: 400,
      [`/%61rtifacts/r/${ticket}`]: 400,
      [`/artifacts/r/${ticket}/`]: 400,
      [`/index.php/artifacts/r/${ticket}`]: 404,
      [`/%69ndex.php/artifacts/r/${ticket}`]: 404,
      [`//index.php/artifacts/r/${ticket}`]: 404,
      [`/index.php${path}/v/1/download`]: 404,
      // A static file of the public folder, through the content path.
      '/artifacts/%72/..%2f..%2fbundles/nowoartifactkit/js/artifact-kit.js': 400,
      '/%61rtifacts/r/..%2f..%2fbundles/nowoartifactkit/js/artifact-kit.js': 400,
      '/artifacts/r/..%2f..%2fbundles/nowoartifactkit/js/artifact-kit.js': 400,
    };
    const origin = new URL(page.url()).origin;
    for (const [raw, status] of Object.entries(expected)) {
      const response = await page.request.get(origin + raw, { headers: { 'Sec-Fetch-Dest': 'iframe' } });
      expect(response.status(), raw).toBe(status);
      expect(await response.text(), raw).toBe('');
    }
    // HEAD on the download frees its place at once: more of them than the gate has places.
    for (let i = 0; i < 6; i++) {
      expect((await page.request.head(`${path}/v/1/download`)).status()).toBe(200);
    }
    await context.close();
  });

  test('an artifact that moves its own frame to its address with an encoded letter gains nothing', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Encoded', browserName), 'hostile-encoded.html');
    const viewer = await context.newPage();
    const before = await spy(page);
    const answers: { url: string; status: number; policy: string }[] = [];
    viewer.on('response', (r) => {
      if (/\/artifacts\/(r|%72)\//.test(r.url())) {
        answers.push({ url: r.url(), status: r.status(), policy: r.headers()['content-security-policy'] ?? '' });
      }
    });
    await viewer.goto(path);
    await expect.poll(() => answers.some((a) => a.url.includes('/%72/') && a.status >= 400)).toBe(true);
    if (browserName === 'webkit') {
      // This engine decodes the letter before it sends the request, so the server sees the normal address: the same
      // isolation, and the same ticket (three loads in all, then a page without scripts).
      expect(answers.filter((a) => a.status === 200).length).toBeLessThanOrEqual(3);
      for (const a of answers) {
        expect(a.policy).toMatch(/^sandbox(;| allow-scripts;)/);
      }
    } else {
      expect(answers.filter((a) => a.url.includes('/%72/')).map((a) => a.status)).toEqual([400]);
    }
    expect((await spy(page)).dirty.length).toBe(before.dirty.length);
    await context.close();
  });
});

test.describe('hostile SVG', () => {
  test('no script, no external reference and no frame in foreignObject; SVG gets the static policy', async ({ browser, browserName, baseURL }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Hostile SVG', browserName), 'hostile.svg');
    const viewer = await context.newPage();
    const console = new ConsoleWatch(viewer, EXPECTED_BLOCKS);
    const seen = recordRequests(viewer);
    const content = viewer.waitForResponse((r) => r.url().includes(CONTENT_PATH));
    await viewer.goto(path);
    const answer = await content;
    const headers = await answer.allHeaders();
    expect(headers['content-security-policy']).toBe(STATIC_POLICY);
    expect(headers['content-type']).toBe('image/svg+xml; charset=UTF-8');
    await expect(viewer.getByTestId('artifact-kit-iframe')).toHaveAttribute('sandbox', '');
    await expect(viewer.getByTestId('artifact-kit-warning')).toContainText('This page does not run code.');

    await viewer.waitForTimeout(2_000);
    expect(leaks(seen, baseURL!), 'requests that left the SVG').toEqual([]);
    expect(viewer.frames().filter((f) => f.url().includes('/_harness/')).map((f) => f.url())).toEqual([]);
    console.expectClean();
    await context.close();
  });

  test('an SVG with a link element is refused at publishing', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    await page.goto('/artifacts/s/team-a/new');
    await page.locator('input[name="artifact_kit_publish[title]"]').fill(title('Refused SVG', browserName));
    await page.locator('input[name="artifact_kit_publish[file]"]').setInputFiles({
      name: 'refused-link.svg',
      mimeType: 'image/svg+xml',
      buffer: fixture('refused-link.svg'),
    });
    await page.locator('form[name="artifact_kit_publish"] button[type="submit"]').click();
    await expect(page.getByText('The SVG may not contain link or meta elements.')).toBeVisible();
    expect(new URL(page.url()).pathname).toBe('/artifacts/s/team-a/new');
    await context.close();
  });
});

test.describe('weaker host policies (harness, contract 9.1 test 3)', () => {
  /** Waits for a frame whose address contains `part` (or makes sure none appears). */
  async function frameAt(page: Page, part: string, appears: boolean): Promise<void> {
    if (appears) {
      await expect.poll(() => page.frames().some((f) => f.url().includes(part)), { timeout: 10_000 }).toBe(true);
    } else {
      await page.waitForTimeout(2_500);
      expect(page.frames().map((f) => f.url()).filter((u) => u.includes(part))).toEqual([]);
    }
  }

  test('an artifact that moves its own frame to an application page: stopped by the kit, loaded with frame-src missing or self', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Nav host', browserName), 'hostile-nav-host.html');
    const id = path.split('/').pop();

    const viewer = await context.newPage();
    await viewer.goto(path);
    await frameAt(viewer, '/_harness/landing', false);

    const control = await context.newPage();
    await control.goto(`/_harness/frame/path/team-a/${id}`);
    await frameAt(control, '/_harness/landing', false);

    for (const mode of ['self', 'none']) {
      const weak = await context.newPage();
      await weak.goto(`/_harness/frame/${mode}/team-a/${id}`);
      await frameAt(weak, '/_harness/landing?from=artifact', true);
      const landing = weak.frames().find((f) => f.url().includes('/_harness/landing'))!;
      const user = await landing.locator('#landing').getAttribute('data-user');
      // Annex A: Chromium and Firefox load it without the session; WebKit sends the session cookie. Either way the
      // isolation failed, as it must without the kit's rule.
      expect(user, `${mode}: signed in as`).toBe(browserName === 'webkit' ? 'alice' : 'nobody');
    }
    await context.close();
  });

  test('an artifact that moves its own frame to another site: stopped by the kit and by self, gone with frame-src missing', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Nav away', browserName), 'hostile-nav-away.html');
    const id = path.split('/').pop();

    const viewer = await context.newPage();
    await viewer.goto(path);
    await frameAt(viewer, 'from=away', false);

    for (const mode of ['path', 'self']) {
      const held = await context.newPage();
      await held.goto(`/_harness/frame/${mode}/team-a/${id}`);
      await frameAt(held, 'from=away', false);
    }

    const open = await context.newPage();
    await open.goto(`/_harness/frame/none/team-a/${id}`);
    await frameAt(open, '127.0.0.1', true);
    await context.close();
  });
});
