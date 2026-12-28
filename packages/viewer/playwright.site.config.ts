import { defineConfig } from '@playwright/test';

/** For docker/test-site.sh, which starts the sites. */
export default defineConfig({
  testDir: 'test/site',
  fullyParallel: true,
  workers: 6,
  timeout: 45_000,
  expect: { timeout: 15_000 },
  reporter: 'list',
  use: { viewport: { width: 1200, height: 700 } },
  projects: (['chromium', 'firefox', 'webkit'] as const).map((name) => ({ name, use: { browserName: name } })),
});
