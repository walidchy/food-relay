# Food Relay

[![Food Relay CI](https://github.com/walidchy/food-relay/actions/workflows/ci.yml/badge.svg)](https://github.com/walidchy/food-relay/actions/workflows/ci.yml)

Food Relay is an open-source donation tracker for food rescue organizations. It records what a donor offers, what gets collected, how it gets split between receiving sites, and what each site confirms receiving.

[Install Food Relay for your network](deploy/README.md) to run it on your own server with HTTPS and PostgreSQL.

## What you can do

| Role | Access |
| --- | --- |
| Coordinator | Set up partners and members, announce donations, schedule and confirm pickups, divide quantities between sites, confirm departures, record receipts, resolve discrepancies, review activity and download a CSV. |
| Donor | Announce donations for their organization and follow its progress. |
| Receiving site | See its assigned deliveries and record what arrived. |

Each donation represents one product and one unit. The coordinator can allocate one donation to several sites. A donation closes once all collected units are allocated, every site has submitted a receipt, and the full quantity of any shortage has been accounted for.

Open **Pickups** to review today’s, upcoming and overdue collections. In a donation record, the coordinator can confirm the requested date or set a new date and optional time window. The donor sees the confirmed schedule. The workspace uses `Africa/Casablanca` by default. Set `FOOD_RELAY_PICKUP_TIMEZONE` to change it for your installation.

Open **Dispatch** to see deliveries awaiting departure or receipt. Confirm the departure with an optional handoff note for the receiving site. If an allocation goes to the wrong site, cancel it before departure and allocate that quantity again. The donation history records both actions.

Set how many hours the receiving site has to confirm receipt when recording departure. Open **Overdue receipts** from the overview or dispatch queue to see the earliest missed deadlines, with site contacts and the receipt form on each card. A recorded receipt removes the delivery from the queue. **Refresh queue** rechecks the deadlines and receipts. The default is 24 hours. Set `FOOD_RELAY_RECEIPT_WINDOW_HOURS` to a whole number from 1 to 720 to change it. Earlier deliveries with a recorded departure use the configured default.

Open **Discrepancies** to see deliveries with shortages, oldest receipts first. Record all or part of the remaining quantity as returned, damaged or other, with a note for each entry. The delivery stays in the queue until the shortage is fully accounted for. The donation record shows each entry, and reports reflect the remaining quantity.

Coordinators can correct a collected quantity or a recorded receipt with a reason. The history shows both quantities. A receipt can be corrected until the first discrepancy resolution is saved. When some of the collection cannot be sent to a site, record an outcome under **Account for unallocated food**. This quantity leaves the available balance and appears in reports and the CSV.

In **Team**, coordinators can add donor and receiving organizations, generate invitation links and manage member access. Invitation links expire after 48 hours and are consumed when the account is created. The coordinator copies the link and shares it with the person invited. Suspending a member invalidates their sessions.

Coordinators can save a site address, contact name, phone number and handoff instructions for each partner. Pickup cards use the address recorded on the donation and show the donor's operational contact. Dispatch cards show the receiving site's details. Receiving site members can see the details of their own site on their deliveries.

A donor or coordinator can cancel a donation before collection and record a reason. Canceled donations remain in the history and CSV and leave the pickup agenda.

Open **Reports** to review an inclusive pickup date range. The dashboard uses the confirmed pickup date when available and shows the current collection, delivery and discrepancy totals for those donations. Quantities stay separate by unit and are grouped by receiving site and by week or month. Canceled donations are counted separately. The CSV uses the same pickup date range.

Open **Notifications** from the workspace header to see activity relevant to your role. Open a notification to mark it as read and go to the donation. Read status is personal, and **Mark all as read** covers updates up to the last fetched notification. The unread badge refreshes while the page is visible.

Choose English or French on the sign-in page or in the workspace. Search by product, donor or reference (for example, `FR-0004`). Use **Copy donation link** in a donation record to share it with a teammate who has access.

Workspace sections and donation status filters stay in the URL. You can bookmark a section, share the filtered list with a teammate, or use your browser's Back button to return to an earlier view.

## Try the demo

The demo uses fictional records. The **Seasonal vegetables** donation has 40 crates collected. Maison Solidaire received its 25 crates, and Centre Al Amal received 13 of its 15. As the coordinator, open **Discrepancies** and record one crate as **Returned** with a note. Record the final crate as **Damaged** with another note. The donation closes with 38 crates received and both outcomes in its history.

For a pickup exercise, open **Apples** from **Pickups**, choose a date and a time window, then sign in as `donor@example.test` to see the confirmed schedule.

For a dispatch exercise, open **Carrots** as the coordinator. If the existing workspace has no Carrots delivery, allocate 10 kg to Centre Al Amal. Then confirm its departure in **Dispatch** and sign in as `receiver-two@example.test` to record the receipt.

### Local setup

You need PHP 8.2+ with PDO PostgreSQL, Composer, Node.js 22+ and PostgreSQL. Create an empty database and a database user that can create its tables, then fill in the database settings in `.env`.

```sh
git clone https://github.com/walidchy/food-relay.git
cd food-relay
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

On PowerShell, use `Copy-Item .env.example .env`. To seed the demo, set `FOOD_RELAY_DEMO=true` and set `FOOD_RELAY_DEMO_PASSWORD` to a local password of 12 to 72 bytes.

```sh
php artisan migrate
php artisan db:seed
npm run build
php artisan serve --host=127.0.0.1
```

Open <http://127.0.0.1:8000>. The sign-in page offers the demo accounts `coordinator@example.test`, `donor@example.test` and `receiver@example.test`. Use your chosen demo password. You can also use `receiver-two@example.test` for Centre Al Amal.

### Docker Compose

Copy `.env.example` to `.env` and set a `DB_PASSWORD`. To generate an application key with Docker, run the command below and put the output in `APP_KEY` with the prefix `base64:`.

```sh
docker run --rm php:8.4-cli-alpine php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

```sh
docker compose up --build -d --wait
docker compose exec app php artisan migrate
```

To load the fictional workspace, set the demo variables described above before starting Compose, then run the seeder.

```sh
docker compose exec app php artisan db:seed
```

Open <http://127.0.0.1:8000>. The Compose stack is for local development.

### Start with an empty network

Leave `FOOD_RELAY_DEMO=false` and skip `db:seed`. Create the first coordinator account on the application host. The command prompts for the password.

```sh
php artisan relay:member coordinator@example.org --name="Network Coordinator" --network="Local Food Network" --organization="Coordination Team" --role=coordinator
```

Sign in with that account and use **Team** to add partners and invite members. An operator with host access can recover a password with `php artisan relay:password member@example.org`. The command prompts for the password and invalidates the member’s previous sessions.
With Compose, prefix either Artisan command with `docker compose exec app`.

Signed-in members can open **Account** to change their password. The current session stays active and other sessions must sign in again.

For a hosted workspace, follow the [production installation guide](deploy/README.md).

## Backup and restore

The Compose database can export a PostgreSQL archive. Use a distinct filename for each copy and keep the backup and the application key in restricted storage. [PostgreSQL backup documentation](https://www.postgresql.org/docs/18/app-pgdump.html)

```sh
docker compose exec -T db sh -c 'pg_dump -Fc -U "$POSTGRES_USER" -f /tmp/food-relay-backup.dump "$POSTGRES_DB"'
docker compose cp db:/tmp/food-relay-backup.dump ./food-relay-backup.dump
```

To verify a backup, restore it into a new database and check that the donation records are present. [PostgreSQL restore documentation](https://www.postgresql.org/docs/18/app-pgrestore.html)

```sh
docker compose cp ./food-relay-backup.dump db:/tmp/food-relay-restore.dump
docker compose exec -T db sh -c 'createdb -U "$POSTGRES_USER" food_relay_restore'
docker compose exec -T db sh -c 'pg_restore --exit-on-error -U "$POSTGRES_USER" -d food_relay_restore /tmp/food-relay-restore.dump'
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d food_relay_restore -c "SELECT count(*) FROM donations;"'
```

## Development

Laravel serves the API and session-authenticated React app on the same origin. PostgreSQL stores donations, allocations and the activity history. The backend checks workspace membership on every donation request. It applies collection, allocation, receipt and resolution updates in transactions and locks the donation before checking quantities. The CSV export includes pickup dates, quantities and current status.

```sh
npm run build
php artisan test
```

Tests default to an isolated in-memory SQLite database. For PostgreSQL verification, set `DB_CONNECTION=pgsql` and point the `DB_*` variables at an **empty, dedicated test database**. The tests manage that database with Laravel's `RefreshDatabase` trait.

Run the browser test after building the frontend. It creates a temporary SQLite database, provisions the first coordinator, and exercises a donation across three accounts. Port 8214 is used for the temporary app.

```sh
npx playwright install chromium
npm run test:browser
```

GitHub Actions runs tests on SQLite and PostgreSQL, restores a backup, and repeats the browser workflow against the production stack over HTTPS. It also verifies that the completed delivery is still there after stopping and starting the containers.

Food Relay is licensed under the [MIT License](LICENSE).
