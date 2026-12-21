import { test, expect, type Page } from '@playwright/test';
import { ConsoleWatch, contentFrame, fixture, openViewer, person, publish, signIn, title } from './support';

/**
 * The demo and the kit's UiKit pages with JavaScript on (REQ-DEMO-013/014/015): sign-in, lists, publish, versions,
 * restore, rename, trash and restore, the administrator's block, roles and scopes, two people at once, the focus guard.
 */

/** Opens a confirm dialog of a UiKit action and confirms it. */
async function confirmAction(page: Page, label: string): Promise<void> {
  await page.locator('button[data-nowo-confirm-open]', { hasText: label }).first().click();
  const dialog = page.locator('dialog[open]');
  await expect(dialog).toBeVisible();
  await dialog.locator('.nowo-ui-confirm__submit').click();
}

test.describe('demo shell and kit pages', () => {
  test('home, sign-in and the team lists render without console errors', async ({ page }) => {
    const console = new ConsoleWatch(page);
    await page.goto('/');
    await expect(page.getByTestId('demo-teams')).toBeVisible();
    await signIn(page, 'bob');
    await expect(page.getByTestId('demo-team-team-a')).toContainText('editor');
    await expect(page.getByTestId('demo-team-team-b')).toContainText('viewer');
    await page.getByTestId('demo-nav-team-a').click();
    await expect(page).toHaveURL(/\/artifacts\/s\/team-a$/);
    await page.goto('/artifacts/s/team-a/trash');
    await expect(page.locator('h1')).toBeVisible();
    await page.goto('/artifacts/s/team-a/new');
    await expect(page.locator('input[name="artifact_kit_publish[file]"]')).toBeAttached();
    await expect(page.getByTestId('artifact-kit-publish-rules')).toBeVisible();
    console.expectClean();
  });

  test('roles and scopes: a viewer cannot publish, another team sees nothing, the admin list is for administrators', async ({ browser, browserName }) => {
    const alice = await person(browser, 'alice');
    const name = title('Scoped', browserName);
    const path = await publish(alice.page, 'team-a', name, 'report-v1.html');

    const carol = await person(browser, 'carol');
    expect((await carol.page.goto('/artifacts/s/team-a/new'))!.status()).toBe(403);
    await carol.page.goto('/artifacts/s/team-a');
    await expect(carol.page.getByText(name)).toBeVisible();

    const dave = await person(browser, 'dave');
    expect((await dave.page.goto(path))!.status()).toBe(404);
    expect((await dave.page.goto(path.replace('/team-a/', '/team-b/')))!.status()).toBe(404);
    expect((await dave.page.goto('/artifacts/s/team-a'))!.status()).toBe(404);
    await dave.page.goto('/artifacts/s/team-b');
    await expect(dave.page.getByText(name)).toHaveCount(0);

    // Not even the manager of a team: the administrators' pages need ROLE_ADMIN (and the access policy).
    expect((await alice.page.goto('/artifacts/admin'))!.status()).toBe(404);
    for (const p of [alice, carol, dave]) {
      await p.context.close();
    }
  });

  test('two people open the same artifact at the same time', async ({ browser, browserName }) => {
    const alice = await person(browser, 'alice');
    const path = await publish(alice.page, 'team-a', title('Together', browserName), 'report-v1.html');
    const carol = await person(browser, 'carol');
    const [one, two] = await Promise.all([openViewer(alice.page, path), openViewer(carol.page, path)]);
    await expect(one.locator('#version-marker')).toHaveText('Version one of the report.');
    await expect(two.locator('#version-marker')).toHaveText('Version one of the report.');
    // Each person has their own ticket.
    const [a, c] = await Promise.all([
      alice.page.getByTestId('artifact-kit-iframe').getAttribute('src'),
      carol.page.getByTestId('artifact-kit-iframe').getAttribute('src'),
    ]);
    expect(a).not.toBe(c);
    await expect(carol.page.getByTestId('artifact-kit-warning')).toContainText('Alice (manager, Team A)');
    await alice.context.close();
    await carol.context.close();
  });

  test('Markdown is rendered by the host, its HTML never runs', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'bob');
    const path = await publish(page, 'team-a', title('Notes', browserName), 'notes.md');
    const frame = await openViewer(page, path);
    await expect(frame.locator('pre')).toContainText('<script>alert(1)</script>');
    await expect(page.getByTestId('artifact-kit-iframe')).toHaveAttribute('sandbox', '');
    await context.close();
  });
});

test.describe('versions, rename, trash, block', () => {
  test('publish a new version, open the old one, restore it', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'bob');
    const console = new ConsoleWatch(page);
    const path = await publish(page, 'team-a', title('Versions', browserName), 'report-v1.html');

    await page.goto(`${path}/publish`);
    await page.locator('input[name="artifact_kit_publish[file]"]').setInputFiles({ name: 'report-v2.html', mimeType: 'text/html', buffer: fixture('report-v2.html') });
    await page.locator('form[name="artifact_kit_publish"] button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname === path);
    let frame = await contentFrame(page);
    await expect(frame.locator('#version-marker')).toHaveText('Version two of the report.');

    await page.goto(`${path}?version=1`);
    frame = await contentFrame(page);
    await expect(frame.locator('#version-marker')).toHaveText('Version one of the report.');
    await expect(page.getByTestId('artifact-kit-bar')).toContainText('Version 1');

    await page.getByTestId('artifact-kit-versions-panel').locator('summary').click();
    await page.getByTestId('artifact-kit-version-1').locator('button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname === path);
    frame = await contentFrame(page);
    await expect(frame.locator('#version-marker')).toHaveText('Version one of the report.');
    await expect(page.getByTestId('artifact-kit-bar')).toContainText('Version 3');
    await expect(page.getByTestId('artifact-kit-version-3')).toBeAttached();
    console.expectClean();
    await context.close();
  });

  test('rename, then trash and restore from the trash', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const console = new ConsoleWatch(page);
    const path = await publish(page, 'team-a', title('Rename me', browserName), 'report-v1.html');
    const renamed = title('Renamed', browserName);

    await page.goto(`${path}/rename`);
    await page.locator('input[name="artifact_kit_rename[title]"]').fill(renamed);
    await page.locator('form[name="artifact_kit_rename"] button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname === path);
    await expect(page.getByTestId('artifact-kit-bar')).toContainText(renamed);
    await page.goto('/artifacts/s/team-a');
    await expect(page.getByText(renamed)).toBeVisible();

    await page.goto(path);
    await confirmAction(page, 'Move to the trash');
    await page.waitForURL(/\/artifacts\/s\/team-a$/);
    await expect(page.getByText(renamed)).toHaveCount(0);

    await page.goto('/artifacts/s/team-a/trash');
    const row = page.locator('tr', { hasText: renamed });
    await expect(row).toBeVisible();
    // Wait for the restore POST to answer before leaving the page (a goto right after the click may cancel it).
    const restored = page.waitForResponse((r) => r.request().method() === 'POST');
    await row.getByRole('button', { name: 'Restore' }).click();
    await restored;
    await page.waitForLoadState('load');
    await page.goto('/artifacts/s/team-a');
    await expect(page.getByText(renamed)).toBeVisible();
    console.expectClean();
    await context.close();
  });

  test('the administrator blocks without opening, then unblocks', async ({ browser, browserName }) => {
    const alice = await person(browser, 'alice');
    const name = title('Blocked', browserName);
    const path = await publish(alice.page, 'team-a', name, 'report-v1.html');

    const root = await person(browser, 'root');
    const console = new ConsoleWatch(root.page);
    await root.page.goto('/artifacts/admin');
    const row = root.page.locator('tr', { hasText: name });
    await expect(row).toBeVisible();
    await expect(row.locator('a')).toHaveCount(0);
    await row.locator('button[data-nowo-confirm-open]').click();
    await root.page.locator('dialog[open] .nowo-ui-confirm__submit').click();
    await expect(root.page.locator('tr', { hasText: name }).getByTestId('artifact-kit-row-state')).toContainText('Blocked');

    expect((await alice.page.goto(path))!.status()).toBe(404);
    await alice.page.goto('/artifacts/s/team-a');
    const listed = alice.page.locator('tr', { hasText: name });
    await expect(listed.locator('a[data-testid="artifact-kit-row-title"]')).toHaveCount(0);

    await root.page.locator('tr', { hasText: name }).getByRole('button', { name: 'Unblock' }).click();
    await expect(root.page.locator('tr', { hasText: name }).getByTestId('artifact-kit-row-state')).not.toContainText('Blocked');
    expect((await alice.page.goto(path))!.status()).toBe(200);
    console.expectClean();
    await alice.context.close();
    await root.context.close();
  });
});

test.describe('focus guard (contract 4.4)', () => {
  test('the frame is inert until entered, and stays inert while a text field is on the page', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Focus', browserName), 'report-v1.html');
    // The pointer away from where the frame will be (a pointer already over its box releases it, by design).
    await page.mouse.move(0, 0);
    const frame = await openViewer(page, path);
    await expect(frame.locator('#scripted')).toHaveText('Scripts ran inside the sandbox.');
    const iframe = page.getByTestId('artifact-kit-iframe');
    // The inert frame does not take the pointer: its box does (and releases the frame when the pointer enters it).
    const box = page.locator('[data-nowo-artifact-kit-box]');
    await expect(iframe).toHaveAttribute('inert', '');

    // Keyboard: "Enter the content".
    await page.getByTestId('artifact-kit-enter').focus();
    await page.keyboard.press('Enter');
    await expect(iframe).not.toHaveAttribute('inert');

    // Back outside: a click on a control of the page around (the versions panel) makes it inert again; the pointer
    // entering the box releases it.
    await page.getByTestId('artifact-kit-versions-panel').locator('summary').click();
    await expect(iframe).toHaveAttribute('inert', '');
    await box.hover();
    await expect(iframe).not.toHaveAttribute('inert');

    // A text field appears outside the bar: inert, the notice shows, and the pointer no longer releases it.
    await page.evaluate(() => {
      const field = document.createElement('textarea');
      field.setAttribute('aria-label', 'A host field');
      document.body.prepend(field);
    });
    await expect(page.getByTestId('artifact-kit-fields')).toBeVisible();
    await expect(iframe).toHaveAttribute('inert', '');
    await expect(page.getByTestId('artifact-kit-enter')).toBeDisabled();
    await page.mouse.move(0, 0);
    await box.hover();
    await expect(iframe).toHaveAttribute('inert', '');
    await context.close();
  });

  test('a field with an unknown type, or inside a web component, keeps the frame inert too', async ({ browser, browserName }) => {
    const { context, page } = await person(browser, 'alice');
    const path = await publish(page, 'team-a', title('Shadow', browserName), 'report-v1.html');
    const add: Record<string, () => void> = {
      'unknown type': () => {
        const field = document.createElement('input');
        field.setAttribute('type', 'foo');
        document.body.prepend(field);
      },
      'open shadow root': () => {
        const inner = document.createElement('div');
        inner.attachShadow({ mode: 'open' }).append(document.createElement('input'));
        const host = document.createElement('div');
        host.attachShadow({ mode: 'open' }).append(inner);
        document.body.prepend(host);
      },
    };
    for (const [what, field] of Object.entries(add)) {
      await page.mouse.move(0, 0);
      await openViewer(page, path);
      const iframe = page.getByTestId('artifact-kit-iframe');
      const box = page.locator('[data-nowo-artifact-kit-box]');
      await box.hover();
      await expect(iframe, what).not.toHaveAttribute('inert');
      await page.evaluate(field);
      await expect(page.getByTestId('artifact-kit-fields'), what).toBeVisible();
      await page.mouse.move(0, 0);
      await box.hover();
      await expect(iframe, what).toHaveAttribute('inert', '');
    }
    await context.close();
  });
});
