# Local development

Use Docker Compose for the [demo setup](../README.md#run-the-demo), or run Laravel and Vite with PHP 8.2 or newer, PDO PostgreSQL, Composer, Node.js 22 or newer and PostgreSQL.

## Run without Docker

Create a PostgreSQL database and a user that can create its tables. The template uses `food_relay` for both names. Start with a fresh checkout.

```sh
git clone https://github.com/walidchy/food-relay.git
cd food-relay
composer install
npm ci
cp .env.example .env
```

On PowerShell, use `Copy-Item .env.example .env` in place of `cp`. In `.env`, set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` to match your local database. Keep that file private. Then run the following in the same directory.

```sh
php artisan key:generate
php artisan migrate
npm run build
php artisan serve --host=127.0.0.1
```

Open <http://127.0.0.1:8000>. For sample data, set `FOOD_RELAY_DEMO=true` and a `FOOD_RELAY_DEMO_PASSWORD` of 12 to 72 bytes before running `php artisan db:seed`. The [workspace guide](workspace.md#try-the-sample-records) lists the demo accounts and exercises.

## Start with an empty network

Leave demo mode disabled. Create the first coordinator with the command below. The command prompts for the password.

```sh
php artisan relay:member coordinator@example.org --name="Network Coordinator" --network="Local Food Network" --organization="Coordination Team" --role=coordinator
```

An operator can recover access with `php artisan relay:password member@example.org`. Changing a password this way invalidates the member's previous sessions. In a local Compose stack, prefix each Artisan command with `docker compose exec app`. See the [production guide](../deploy/README.md) to host the workspace over HTTPS.

## Run the tests

```sh
npm run lint
npm run build
php artisan test
```

Tests default to in-memory SQLite. To test with PostgreSQL, set `DB_CONNECTION=pgsql` and point the `DB_*` variables at an empty test database. Laravel's `RefreshDatabase` trait manages the schema and fixtures in that database.

Run the browser test after building the frontend. It starts a temporary workspace on port 8214 and exercises the donation workflow across three accounts.

```sh
npx playwright install chromium
npm run test:browser
```

GitHub Actions tests both databases, restores a backup and repeats the browser workflow against the HTTPS production stack. It checks that the completed delivery persists across a container restart.

## Repository map

| Path | What's there |
| --- | --- |
| [`app/`](../app) and [`routes/`](../routes) | Laravel API, session and workspace access, donation workflows. |
| [`resources/js/`](../resources/js) | React workspace and English and French interface strings. |
| [`database/`](../database) | Migrations and fictional demo fixtures. |
| [`tests/`](../tests) | Feature and browser tests. |
| [`deploy/`](../deploy) | Production setup, Caddy and PostgreSQL initialization. |
