# Environment

| Software | Version | Note |
|---|---|---|
| Magento | 2.4.9 | |
| Composer | 2.10 | |
| OpenSearch | 3.3.1 | used by DDEV |
| MariaDB | 12.3 | DDEV `db` service; former source of the pgloader migration (the PG `db` is a fresh install since 2026-12-22) |
| PostgreSQL | 17 | DDEV `postgres` service, the version Harbuz_Db supports now; extension `citext` required |
| PHP | 8.5 | used by DDEV |

Run `bin/magento` inside DDEV (`ddev exec`): the host name `postgres` only resolves in the containers.

## Testing

Stock Magento tests, run in the web container (`ddev ssh`). Details and the P0.2 steps: `test-plan.md`.

| Run | Command |
|---|---|
| Unit (Harbuz) | `cd dev/tests/unit && ../../../vendor/bin/phpunit ../../../app/code/Harbuz/Db/Test/Unit` |
| Integration, PostgreSQL | `cd dev/tests/integration && ../../../vendor/bin/phpunit -c phpunit.pgsql.xml [--filter X] [path]` |
| Integration, MariaDB baseline | `cd dev/tests/integration && ../../../vendor/bin/phpunit -c phpunit.mysql.xml [--filter X] [path]` |

Both integration runs install into the test DB `magento_integration_tests` (create it once on each server), with
the sandbox in `dev/tests/integration/tmp/sandbox-*` and OpenSearch prefixes `it_pgsql` / `it_mysql`. The PG harness
files live in `dev/tests/integration/` (`phpunit.{pgsql,mysql}.xml`, `etc/install-config-{pgsql,mysql}.php`,
`etc/di/preferences/harbuz.php`, `framework/bootstrap-pgsql.php`, `framework/Harbuz/`): composer does not ship
them, so `composer install` keeps them, and `.gitignore` whitelists them (Magento's own
`dev/tests/integration/.gitignore` hides `*.xml` and `etc/*.php`: add those with `git add -f`). After a Magento
upgrade compare `framework/bootstrap-pgsql.php` with the new `framework/bootstrap.php`.

## Probe scripts (`var/harbuz-probe/`)

Ad-hoc, not part of the module. Each guards the real database: `db` is set read-only for the run
(`default_transaction_read_only`, reset on exit) and caches are cleared, since the DDL cache is keyed by table name only.

| Script | What it does |
|---|---|
| `ddev exec bash var/harbuz-probe/install-probe.sh` | Fresh `setup:install` on PG into DB `harbuz_install_probe`, with its own `etc`/`var` under `var/harbuz-probe/install/` (`--magento-init-params`, so `app/etc/env.php` is not touched) and OpenSearch prefix `harbuz_install_probe`. `DISABLE=<modules csv>` passes `--disable-modules`, e.g. the `*SampleData` modules. Output: `var/harbuz-probe/install/install.log`; logs go to `var/log/` |
| `ddev exec bash var/harbuz-probe/upgrade-clone.sh` | Recreates `db_pgtest` from `db` (`CREATE DATABASE ... TEMPLATE db`) and runs `setup:upgrade` on it (`clone-env.sh`: `MAGENTO_DC__OVERRIDE`) |
| `ddev exec bash var/harbuz-probe/fresh-install-db.sh` | **Destructive:** drops the PG dev DB `db` and runs a fresh `setup:install` into it with the dev site's settings (base URL, `en_US`, `Europe/Berlin`, `EUR`, OpenSearch prefix `m2`), then restores the admin password hash from `backup/admin-password-hash.txt`. Removes `install/date` from `app/etc/env.php` first, otherwise the install reads the empty store tables. The installer adds its defaults to `env.php` (MySQL `model`/`driver_options` on the PG connection, block_html/full_page caches on): restore the backup with the new install date afterwards |
| `sh var/harbuz-probe/reindex-clone.sh` (host) | Recreates `db_pgtest` and runs a full reindex on it |

Errors that core catches (or that `Sql\EmptyNumberFixer` retries) are not in the command output, only in the server
log: `docker logs ddev-m2-postgres`. To see a run's DDL: `ALTER DATABASE <db> SET log_statement = 'ddl'` (reset after).
