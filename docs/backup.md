# Back up and restore PostgreSQL

The commands below use the local Compose file. For a hosted workspace, replace `docker compose` with `docker compose --env-file .env.production -f compose.production.yaml`.

## Back up the database

Use a distinct filename for each backup. Keep the backup and a copy of the environment file in restricted storage. [PostgreSQL backup documentation](https://www.postgresql.org/docs/18/app-pgdump.html)

```sh
docker compose exec -T db sh -c 'pg_dump -Fc -U "$POSTGRES_USER" -f /tmp/food-relay-backup.dump "$POSTGRES_DB"'
docker compose cp db:/tmp/food-relay-backup.dump ./food-relay-backup.dump
```

## Verify the backup

Restore into a new database and check whether the expected donations are present. [PostgreSQL restore documentation](https://www.postgresql.org/docs/18/app-pgrestore.html)

```sh
docker compose cp ./food-relay-backup.dump db:/tmp/food-relay-restore.dump
docker compose exec -T db sh -c 'createdb -U "$POSTGRES_USER" food_relay_restore'
docker compose exec -T db sh -c 'pg_restore --exit-on-error -U "$POSTGRES_USER" -d food_relay_restore /tmp/food-relay-restore.dump'
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d food_relay_restore -c "SELECT count(*) FROM donations;"'
```
