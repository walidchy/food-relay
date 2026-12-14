# Install Food Relay on your server

Use the production Compose file on a Linux server with Docker Engine and Docker Compose. Point a DNS A record at the server and allow inbound TCP ports 80 and 443. Caddy uses that hostname to issue and renew the HTTPS certificate. [Caddy automatic HTTPS documentation](https://caddyserver.com/docs/automatic-https)

## Configure and start

Clone the repository and create a private environment file on the server.

```sh
git clone https://github.com/walidchy/food-relay.git
cd food-relay
install -m 600 .env.production.example .env.production
docker run --rm php:8.4-cli-alpine php -r 'printf("APP_KEY=base64:%s\nDB_PASSWORD=%s\nPOSTGRES_ADMIN_PASSWORD=%s\n", base64_encode(random_bytes(32)), bin2hex(random_bytes(32)), bin2hex(random_bytes(32)));'
```

Set `RELAY_DOMAIN` to your hostname without a scheme or port. Copy the three generated values into `.env.production`. The app uses a dedicated PostgreSQL role, and the administrator password stays with the database service. Set `FOOD_RELAY_PICKUP_TIMEZONE` to the network's IANA timezone if it differs from `Africa/Casablanca`.

`FOOD_RELAY_RECEIPT_WINDOW_HOURS` sets the default time for a receiving site to confirm receipt after departure. Coordinators can adjust it per delivery.

```sh
docker compose --env-file .env.production -f compose.production.yaml up --build -d --wait
curl --fail --show-error https://relay.example.org/up
```

Replace `relay.example.org` in the check with your hostname. The app runs migrations at startup. The health endpoint verifies that Laravel can connect to PostgreSQL. The production stack starts with an empty database and leaves the demo disabled. [Laravel deployment and health checks](https://laravel.com/docs/12.x/deployment)

## Create the coordinator

```sh
docker compose --env-file .env.production -f compose.production.yaml exec app \
  php artisan relay:member coordinator@example.org \
  --name="Network Coordinator" --network="Local Food Network" \
  --organization="Coordination Team" --role=coordinator
```

Substitute your coordinator's address and the names for your network. The command prompts for a password. Sign in on the HTTPS site, open **Team**, create the donor and receiving organizations, then generate invitation links for their members.

## Back up and update

Keep a protected copy of `.env.production` and back up the PostgreSQL database. Use the [backup and restore commands](../README.md#backup-and-restore) with `docker compose --env-file .env.production -f compose.production.yaml` in place of `docker compose`.

After taking a backup, update the checkout and rebuild. Keep the same environment file and Compose project so the refreshed installation uses the same database and certificate volumes.

```sh
git pull --ff-only
docker compose --env-file .env.production -f compose.production.yaml up --build -d --wait
```

If the application fails to start, check the migration and web server logs.

```sh
docker compose --env-file .env.production -f compose.production.yaml logs --tail=100 app
```
