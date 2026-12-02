import { defineConfig } from '@playwright/test';
import { e2eEnvironment, phpBinary } from './tests/e2e/environment';

export default defineConfig({
  testDir: './tests/e2e',
  testMatch: '**/*.spec.ts',
  fullyParallel: false,
  workers: 1,
  retries: process.env.CI ? 2 : 0,
  reporter: process.env.CI ? 'github' : 'list',
  globalSetup: './tests/e2e/global-setup.ts',
  globalTeardown: './tests/e2e/global-teardown.ts',
  use: {
    baseURL: 'http://127.0.0.1:8001',
    viewport: { width: 1280, height: 720 },
    trace: 'retain-on-failure',
  },
  webServer: {
    command: `"${phpBinary}" artisan serve --host=127.0.0.1 --port=8001 --no-reload`,
    url: 'http://127.0.0.1:8001/up',
    env: e2eEnvironment,
    reuseExistingServer: false,
    timeout: 120_000,
  },
});
