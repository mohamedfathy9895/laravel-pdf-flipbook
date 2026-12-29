import { availableParallelism } from 'node:os';
import { defineConfig, devices } from '@playwright/test';

const phones = /phone\.spec\.ts/;
export default defineConfig({
  testDir: 'test/browser',
  fullyParallel: true,
  workers: Math.min(6, availableParallelism()),
  timeout: 20_000,
  expect: { timeout: 6_000 },
  reporter: 'list',
  use: { viewport: { width: 1200, height: 700 } },
  projects: [
    { name: 'chromium', testIgnore: phones, use: { browserName: 'chromium' } },
    { name: 'firefox', testIgnore: phones, use: { browserName: 'firefox' } },
    { name: 'webkit', testIgnore: phones, use: { browserName: 'webkit' } },
    { name: 'phone-chromium', testMatch: phones, use: { ...devices['Pixel 7'] } },
    { name: 'phone-webkit', testMatch: phones, use: { ...devices['iPhone 14'] } },
  ],
});
