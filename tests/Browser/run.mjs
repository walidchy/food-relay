import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { randomBytes } from 'node:crypto';

const directory = mkdtempSync(join(tmpdir(), 'food-relay-browser-'));
const database = join(directory, 'acceptance.sqlite');
const env = {
  ...process.env,
  APP_ENV: 'testing',
  APP_DEBUG: 'false',
  APP_URL: 'http://127.0.0.1:8214',
  APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
  APP_CONFIG_CACHE: join(directory, 'config.php'),
  APP_ROUTES_CACHE: join(directory, 'routes.php'),
  ASSET_URL: '',
  BCRYPT_ROUNDS: '4',
  CACHE_STORE: 'array',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: database,
  DB_URL: '',
  FOOD_RELAY_BROWSER_STACK: 'local',
  FOOD_RELAY_DEMO: 'false',
  FOOD_RELAY_PICKUP_TIMEZONE: 'Africa/Casablanca',
  SESSION_DRIVER: 'database',
  SESSION_DOMAIN: 'null',
  SESSION_SECURE_COOKIE: 'false',
};

try {
  writeFileSync(database, '');
  execFileSync('php', ['artisan', 'migrate', '--force'], { env, stdio: 'inherit' });
  execFileSync('php', [
    'artisan', 'relay:member', 'coordinator@example.test',
    '--name=Browser Coordinator', '--network=Browser Network', '--organization=Browser Coordination',
  ], { env, input: 'BrowserFixturePassword2026!\n', stdio: ['pipe', 'inherit', 'inherit'] });
  execFileSync(process.execPath, ['node_modules/@playwright/test/cli.js', 'test', ...process.argv.slice(2)], {
    env, stdio: 'inherit',
  });
} catch (error) {
  process.exitCode = error.status || 1;
  if (!error.status) console.error(error.message);
} finally {
  for (const suffix of ['', '-journal', '-wal', '-shm']) rmSync(database + suffix, { force: true });
  rmdirSync(directory);
}
