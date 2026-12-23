# Food Relay

[![Food Relay CI](https://github.com/walidchy/food-relay/actions/workflows/ci.yml/badge.svg)](https://github.com/walidchy/food-relay/actions/workflows/ci.yml)

Food Relay follows a food donation from the donor to the kitchen that receives it. A coordinator plans pickups, sends deliveries out and chases receipts. Donors and kitchens see their own part, in English or French.

[Run the demo](#run-the-demo) · [Install on your server](deploy/README.md) · [Workspace guide](docs/workspace.md) · [Case study](https://walidchyboub.com/projects/food-relay/)

![The overview: a market stall, a sorting room, a van and a kitchen on one street, each with the crates that wait there](docs/screenshots/overview.webp)

The overview is the street the food travels. Each stop shows how much waits there, and every crate is a real record: select one to open it. All screens here show fictional demo data.

## Follow one donation

1. **A donor announces it.** The coordinator agrees on a date and a time window.
2. **It is collected and divided.** The quantity that arrives can differ from the quantity offered, and one donation can go to several kitchens.
3. **It leaves.** Each delivery gets a deadline for its receipt. When the deadline passes, the delivery moves to the overdue queue, and calls to the kitchen are logged with it.
4. **The kitchen counts it.** If something is missing, the difference stays open until someone records what happened to it.

| | |
| --- | --- |
| ![Pickup planner with one crate label for each pickup](docs/screenshots/pickups.webp) | ![Deliveries on the road, one late and one on time](docs/screenshots/dispatch.webp) |
| ![Thirteen of fifteen crates arrived, with the form that resolves the other two](docs/screenshots/discrepancies.webp) | ![Report with quantities by unit and week](docs/screenshots/reports.webp) |

![The overview, the planner, a donation and sign-in on a phone](docs/screenshots/phone.webp)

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

## Tests

`php artisan test` runs the workflow, access and report tests against SQLite or PostgreSQL. `npm run test:browser` sets up its own database and walks one donation through every role in Chromium, on a desktop and a 320 px screen. GitHub runs both on every push, then builds the containers, restores a backup and tries the production setup over HTTPS. [Development guide](docs/development.md) · [Workflow](.github/workflows/ci.yml)

The case study shows how a [delivery discrepancy](https://walidchyboub.com/projects/food-relay/#screen/5) is resolved.

## Documentation

| Guide | Use it to |
| --- | --- |
| [Workspace guide](docs/workspace.md) | Plan collections, manage deliveries and review reports. |
| [Production deployment](deploy/README.md) | Set up an HTTPS workspace for your organization. |
| [Local development](docs/development.md) | Run Laravel and React locally or run the automated tests. |
| [Backup and restore](docs/backup.md) | Export and verify a PostgreSQL backup. |

Food Relay uses Laravel, React and PostgreSQL and is released under the [MIT License](LICENSE). The drawings are original. [Bricolage Grotesque](https://github.com/ateliertriay/bricolage) and [Instrument Sans](https://github.com/Instrument/instrument-sans) come from Fontsource under the SIL Open Font License, and the interface icons from [Lucide](https://lucide.dev/license).
