import { test, expect } from '@playwright/test';
import { contentFrame, person, publish } from './support';

/**
 * REQ-DEMO-013: README screenshots (PNG here, WebP after `make demo-screenshots`): the viewer with the fixed warning
 * and an artifact running in its sandbox, and the team's list.
 */
const dir = process.env.SCREENSHOT_DIR ?? 'screenshots';

test('screenshots', async ({ browser }) => {
  const { page } = await person(browser, 'alice');
  await page.setViewportSize({ width: 1280, height: 1000 });
  const path = await publish(page, 'team-a', 'Quarterly report', 'report-v1.html');
  await page.goto(path);
  const frame = await contentFrame(page);
  await expect(frame.locator('#scripted')).toHaveText('Scripts ran inside the sandbox.');
  await page.screenshot({ path: `${dir}/viewer.png`, fullPage: true });

  await page.goto('/artifacts/s/team-a');
  await page.screenshot({ path: `${dir}/list.png`, fullPage: true });
});
