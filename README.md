# Food Relay

[![Food Relay CI](https://github.com/walidchy/food-relay/actions/workflows/ci.yml/badge.svg)](https://github.com/walidchy/food-relay/actions/workflows/ci.yml)

Food Relay helps local food rescue organizations track donations from pickup to confirmed receipt. The coordinator dashboard shows today’s pickups, overdue receipts, scheduled follow-ups and open discrepancies. Donors and receiving sites have their own views in English or French.

[Run the demo](#run-the-demo) · [Install on your server](deploy/README.md) · [Read the workspace guide](docs/workspace.md)

![Food Relay coordinator dashboard showing donation totals, urgent work, today’s pickups and recent donations from the fictional demo](docs/images/workspace.jpg)

## Reconcile a delivery

Follow a fictional collection from the pickup planner to dispatch. Compare the receiving site’s confirmation with the dispatched quantity before resolving the discrepancy.

![Partial delivery in the reconciliation queue](docs/screenshots/discrepancies.webp)

## Choose a setup

- For a local demo with fictional records, use the Compose steps below.
- For development with PHP and PostgreSQL already installed, follow [the native setup](docs/development.md#run-without-docker).
- For a private network, follow [the deployment guide](deploy/README.md). Keep the demo seeder disabled.

## Run the demo

Start Docker and check that `docker compose version` works. Clone the repository, copy the environment template and generate values for `APP_KEY` and `DB_PASSWORD`.

```sh
git clone https://github.com/walidchy/food-relay.git
cd food-relay
cp .env.example .env
docker run --rm php:8.4-cli-alpine php -r 'printf("APP_KEY=base64:%s\nDB_PASSWORD=%s\n", base64_encode(random_bytes(32)), bin2hex(random_bytes(32)));'
```

On PowerShell, use `Copy-Item .env.example .env`. In `.env`, paste the generated values, set `FOOD_RELAY_DEMO=true` and choose a `FOOD_RELAY_DEMO_PASSWORD` of 12 to 72 bytes.

```sh
docker compose up --build -d --wait
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
```

Open <http://127.0.0.1:8000> and sign in as `coordinator@example.test` with your demo password. The demo contains fictional data. The [sample exercises](docs/workspace.md#try-the-sample-records) cover pickups, dispatch and shortage resolution.

## Check the web client

With Node.js and npm installed, run `npm ci`, `npm run lint` and `npm run build` from the repository root. Those commands check the client assets. The [CI workflow](.github/workflows/ci.yml) also runs Laravel and browser tests with separate database setup. Use fictional records for receipt exercises.

[Delivery discrepancy](https://walidchyboub.com/projects/food-relay/#screen/5)

## Documentation

| Guide | Use it to |
| --- | --- |
| [Workspace guide](docs/workspace.md) | Plan collections, manage deliveries and review reports. |
| [Production deployment](deploy/README.md) | Set up an HTTPS workspace for your organization. |
| [Local development](docs/development.md) | Run Laravel and React locally or run the automated tests. |
| [Backup and restore](docs/backup.md) | Export and verify a PostgreSQL backup. |

Food Relay uses Laravel, React and PostgreSQL and is released under the [MIT License](LICENSE).
