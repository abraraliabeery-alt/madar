# Dedicated instance (one company on its own server)

A dedicated instance is the same application running for **one company only**, on its own
server and database. It suits large companies that need data isolation, their own backups
and change windows, or hosting inside Saudi Arabia on infrastructure they choose.

## What changes in dedicated mode

Set `DEDICATED_FACILITY_ID=<company id>` and the instance:

- refuses sign-up and the "create a company" pages (web and API), and refuses creating any second company from any screen;
- closes the public marketplace. The home page opens the sign-in page, or the company website with `DEDICATED_HOME=site`;
- shows only that company's public website (`/site/<slug or id>`);
- limits the platform-admin area to the sections in `DEDICATED_ADMIN_ROUTES`: users, roles, reference lists, settings, integrations, logs. Company management, plans and the like are hidden;
- runs everything else (accounting, projects, integrations, two-factor, SSO) as usual.

Leave the variable empty and the application behaves as the normal multi-company platform.

## Moving a company to its own instance

1. **On the shared platform**, look at what will be exported. This dry run writes nothing:

   ```
   php artisan facility:export 42 --dry-run
   ```

   It lists every table with its row count, and warns about any reference that points outside the company.

2. Export it to a folder and a zip:

   ```
   php artisan facility:export 42 --zip
   ```

   The export contains:
   - `manifest.json`: counts, a SHA-256 checksum per file, the source migrations, and the APP_KEY fingerprint;
   - `data/<table>.jsonl`;
   - `files/<disk>/...`: every stored file the company's rows reference.

   It includes user password hashes and encrypted secrets, so **keep it private**.

3. **New server**: copy `.env.dedicated.example` to `.env.dedicated` and fill it in.
   - Use the **same `APP_KEY`** as the source. Integration secrets, 2FA secrets and SSO secrets are encrypted with it and will not open with another key.
   - Set `DEDICATED_FACILITY_ID` to the id shown in the manifest.

4. Start the stack. The app container runs the migrations on start:

   ```
   docker compose --env-file .env.dedicated up -d --build
   ```

5. Import. Always do a dry run first: it runs the whole import inside a transaction and then rolls it back.

   ```
   docker compose cp company-42.zip app:/tmp/company-42.zip
   docker compose exec app php artisan facility:import /tmp/company-42.zip --dry-run
   docker compose exec app php artisan facility:import /tmp/company-42.zip --force
   ```

   The import refuses to write anything when:
   - a checksum does not match, or a file was altered;
   - the APP_KEY differs (override with `--allow-key-mismatch` only if you accept losing the encrypted fields);
   - a source migration has not run here, or a table or column is missing;
   - a company row or a user already exists here with **different** data under the same id;
   - any reference would point to a missing row after the import.

   Identical rows are skipped, so running the import twice is safe. Shared lists such as cities keep this instance's version and show a warning.

   **Import into a fresh database.** Run the migrations only, with no demo seeders. Seeded users would clash with the imported ids.

6. Point the company's domain at the server, then check sign-in, a ledger report and a document download.

## Services (docker-compose.yml)

| service   | role                                                      |
|-----------|-----------------------------------------------------------|
| app       | web (Apache + PHP 8.3); runs the migrations on start      |
| queue     | background jobs: reports, webhooks, integrations, uploads |
| scheduler | scheduled tasks (`schedule:work`)                         |
| mysql     | MySQL 8.4, utf8mb4                                        |
| redis     | cache, sessions, queue                                    |

**Sizing**
- Set `MYSQL_BUFFER_POOL` to 50–70% of the server's RAM. Large ledgers are read from memory, not from disk.
- A company with ~1.3M ledger lines runs comfortably on 4 vCPU and 8 GB RAM with a 4G buffer pool.

**Before going live**
- Put TLS in front of the stack: a reverse proxy, or a load balancer that terminates HTTPS.
- Set `APP_URL` to the https address.

## Backups

`scripts/backup-instance.sh`, for example run daily from cron on the host, writes a dated folder with:

- `database.sql.gz`: the full database (`mysqldump --single-transaction`);
- `storage.tar.gz`: all stored files;
- `company-export.zip`: the portable company export. It can be loaded into any instance with `facility:import`;
- `SHA256SUMS`.

Folders older than `BACKUP_KEEP_DAYS` are removed. Copy `BACKUP_DIR` to storage outside the server (another region or provider) and test a restore regularly.

**Restore the full database**

```
gunzip -c database.sql.gz | docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
docker compose exec -T app tar -C /var/www/html/storage/app -xzf - < storage.tar.gz
```

## Upgrades

1. `git pull`
2. `docker compose --env-file .env.dedicated up -d --build`

Take a backup first. The app container runs pending migrations on start. Run index-heavy migrations outside working hours; the reporting indexes take about 1.5 minutes per 1.3M ledger lines.
