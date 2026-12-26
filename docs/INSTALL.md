# Install CRM Community

## Local workspace

Use a separate checkout for each organisation. Use PHP 8.2+ with PDO SQLite, mbstring, cURL and sessions. Run `php bin/check.php` first. The web server and CLI must use compatible PHP settings.

On macOS or Linux, open a terminal in the repository root.

```sh
export CRM_SETUP_KEY="$(openssl rand -hex 24)"
printf '%s\n' "$CRM_SETUP_KEY"
php -S 127.0.0.1:8080 -t public
```

Keep the displayed setup key private. Open [the installer](http://127.0.0.1:8080), enter that key and choose your own administrator credentials. The country prefix applies only to unprefixed ten-digit numbers. For international data, supply full numbers with a leading plus.

After setup, stop the server, unset the key and restart. Existing accounts disable setup. The built-in PHP server is for local use.

```sh
unset CRM_SETUP_KEY
php -S 127.0.0.1:8080 -t public
```

## Docker Compose

With Docker Compose v2 installed, generate the key as above and run the following instead of the local PHP server.

```sh
docker compose up --build -d
```

Open the same installer. After setup, run `unset CRM_SETUP_KEY` then `docker compose up -d --force-recreate`. Compose binds to localhost and stores data in a named volume. Keep the project name consistent across upgrades. Use `docker compose down` without the volume removal option to stop it. For HTTPS behind a trusted proxy, set CRM_HTTPS=1 and forward traffic to the loopback port. Pass integration variables to the container using a private Compose override. Never put real credentials in tracked files.

## Shared hosting

1. Place the project outside the domain's existing document root. Point a dedicated HTTPS domain or subdomain at its **public** subdirectory. A host must support an isolated document root and private environment variables.
2. Create a sibling directory named `var` beside `public`. Grant the PHP process read and write access to that directory alone. Keep application files read-only. Use local storage with working SQLite locks.
3. Configure CRM_SETUP_KEY as a unique random value of at least 24 characters in the server environment. Do not put it in a URL. Leave CRM_DEMO unset.
4. Complete setup over HTTPS, remove the key and reload PHP. Check that access to application files, the database and Git metadata is impossible through the public domain. Ensure proxy logs omit webhook query values.
5. Set the timezone, add agents, import a small test CSV and verify agent access before onboarding customers. For WhatsApp, continue to [integrations](INTEGRATIONS.md).

## CSV

Save a UTF-8 comma-separated file with a header. Phone is required. Use at most 1,000 records and 2 MB per import. The example uses a fictional North American number.

```csv
name,phone,email,interest,budget,people,score,tags,notes,created_at
Robin Lee,+12025550188,robin@example.test,Design,1500,2,warm,referral,Asked for a call,2026-01-02 10:30:00
```

Use UTC for created_at and the original first contact time when available. Missing timestamps default to import time. Invalid and duplicate offline rows are skipped. Export is a lead summary, not a full backup. Imported records start as new leads and trigger assignment and creation workflows.

## Backups and upgrades

For a native install run the following from the repository root, using an existing private backup directory with restricted permissions. Use unique names. Docker users can stop the service and take a private snapshot of the data volume.

```sh
umask 077
sqlite3 var/community.sqlite ".backup '/private/backup/community-YYYY-MM-DD.sqlite'"
sqlite3 /private/backup/community-YYYY-MM-DD.sqlite 'PRAGMA integrity_check;'
```

Store encrypted copies off the host. Test restoring in an isolated checkout with integrations and workers disabled. For upgrades, back up, stop writers, install the new code while preserving private storage, then restart. Schema migrations run on first access. Verify login, assignments and an inbox thread. To roll back, restore the previous application and its matching database together while all processes are stopped.
