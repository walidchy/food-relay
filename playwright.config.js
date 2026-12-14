import { defineConfig } from '@playwright/test';

const baseURL = 'http://127.0.0.1:8214';

export default defineConfig({
  testDir: './tests/Browser',
  timeout: 120_000,
  workers: 1,
  use: {
    baseURL,
    locale: 'en-US',
    channel: process.env.RELAY_BROWSER_CHANNEL,
    actionTimeout: 12_000,
  },
  webServer: {
    command: 'php artisan serve --host=127.0.0.1 --port=8214',
    url: baseURL + '/up',
    timeout: 30_000,
  },
});
