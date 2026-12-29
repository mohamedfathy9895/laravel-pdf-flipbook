import { availableParallelism } from 'node:os';
import { defineConfig } from '@playwright/test';

/** For docker/test-site.sh, which starts the sites. */
export default defineConfig({
  testDir: 'test/site',
  fullyParallel: true,
  workers: Math.min(6, availableParallelism()),
  timeout: 60_000,
  expect: { timeout: 15_000 },
  reporter: 'list',
  use: { viewport: { width: 1200, height: 700 } },
  projects: (['chromium', 'firefox', 'webkit'] as const).map((name) => ({
    name,
    use: {
      browserName: name,
      // The websites in embed.spec.ts seem to be on the internet, and our sites in a private network.
      ...(name === 'chromium' && { launchOptions: { args: ['--disable-features=LocalNetworkAccessChecks,LocalNetworkAccessForSubframeNavigations'] } }),
    },
  })),
});
