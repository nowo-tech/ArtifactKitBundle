import { defineConfig, devices } from '@playwright/test';
import { readFileSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';

/** Resolve demo PORT from sibling .env / .env.example (demo/symfony8). */
function resolvePort(fallback = 8293): number {
  for (const file of ['.env', '.env.example']) {
    const path = resolve(__dirname, '..', file);
    if (!existsSync(path)) {
      continue;
    }
    const m = readFileSync(path, 'utf8').match(/^PORT=(\d+)/m);
    if (m) {
      return Number(m[1]);
    }
  }
  return fallback;
}

const port = Number(process.env.DEMO_PORT || resolvePort());
// localhost, not 127.0.0.1: browsers send Sec-Fetch-Dest only over HTTPS or to localhost (contract 4.2), and the
// hostile "go to another site" fixture uses 127.0.0.1 as the other site.
const baseURL = process.env.DEMO_BASE_URL || `http://localhost:${port}`;

/** The isolation suite (contract 9.1) runs in the three engines; the screenshots only in Chromium. */
const suite = { testMatch: /.*\.spec\.ts/, testIgnore: /screenshots\.spec\.ts/ };

export default defineConfig({
  testDir: './tests',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  workers: Number(process.env.PW_WORKERS || 2),
  timeout: 60_000,
  expect: { timeout: 10_000 },
  reporter: [['list']],
  use: {
    baseURL,
    trace: 'on-first-retry',
    viewport: { width: 1280, height: 900 },
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] }, ...suite },
    { name: 'firefox', use: { ...devices['Desktop Firefox'] }, ...suite },
    { name: 'webkit', use: { ...devices['Desktop Safari'] }, ...suite },
    {
      name: 'screenshots',
      use: { ...devices['Desktop Chrome'] },
      testMatch: /screenshots\.spec\.ts/,
    },
  ],
});
