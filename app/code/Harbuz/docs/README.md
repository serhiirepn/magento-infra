# Harbuz — documentation

| Path | What lives here | Written when |
|------|-----------------|--------------|
| `roadmap/` | Architecture roadmap: overview + one doc per phase | Planning; checkboxes and Decisions logs updated as work progresses |
| `bench/` | Benchmark reports, one file per run | After every phase (before/after numbers) |
| `research/` | Research notes for Phase X spikes, go/no-go | After each spike |
| `TODO.md` | Open work: what is left of P0.2, links to the GitHub issues, failures not explained yet | Whenever a gap is found or fixed |
| `CHANGELOG.md` | What the driver handles, by date, with the fix | Whenever a gap is fixed (with its issue number) |
| `test-runs/` | Integration test results on both databases, one file per day | After a full run |
| `constraints.md` | Catalogue of integrity constraints added to the schema | Phase 9 (P9.3) |

Conventions: English, Markdown, task IDs (`P2.3`) in headings and commit messages.

The rest of this file: the environment, how to run the tests on both databases, where to fix a driver gap, and the probe
scripts. Update it when one of them changes.

## Environment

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

Stock Magento tests, run with plain phpunit in the web container (`ddev ssh`). MariaDB is the baseline: a failure that
happens only on PostgreSQL is a driver gap and becomes a [GitHub issue](https://github.com/serhiirepn/magento-infra/issues), listed in `TODO.md`. "MySQL" means the DDEV MariaDB service `db` with
Harbuz_Db disabled. MFTF is out of scope.

| Run | Command |
|---|---|
| Unit (Harbuz) | `cd dev/tests/unit && ../../../vendor/bin/phpunit ../../../app/code/Harbuz/Db/Test/Unit` |
| Integration, PostgreSQL | `cd dev/tests/integration && ../../../vendor/bin/phpunit -c phpunit.pgsql.xml [--filter X] [path]` |
| Integration, MariaDB baseline | `cd dev/tests/integration && ../../../vendor/bin/phpunit -c phpunit.mysql.xml [--filter X] [path]` |

Both integration runs install into the test DB `magento_integration_tests` (create it once on each server), with the
sandbox in `dev/tests/integration/tmp/sandbox-*` (kept between runs) and OpenSearch prefixes `it_pgsql` / `it_mysql`, so
the dev indices (`m2`) are left alone.

### Running

- **Subsets** (testsuites in both configs, `--testsuite <name>`). The modules are grouped by how much SQL
  they send through the adapter. UI, CSP, theme and mail tests rarely show a driver bug.
  - `pg-driver`, about 200 test methods: the Framework DB/Model/Mview/Data/Lock/Setup tests, Eav, Indexer, Setup
    and the Harbuz tests. These hit the adapter API directly.
  - `pg-p02`, about 1.9k: the roadmap P0.2 modules Catalog, CatalogSearch, CatalogRule, Inventory and Sales.
  - `pg-impact`, about 3.5k of 6.1k: both of the above, plus CatalogInventory, Quote, Customer, SalesRule,
    ConfigurableProduct, Bundle, the ImportExport modules, URL rewrites and Store.
  - The full default suite has 6.1k test methods, 15k cases with data providers, and takes about 12 hours.
- **Cleanup:** `TESTS_CLEANUP` is `disabled` in both configs. With `enabled`, every phpunit start runs
  `setup:uninstall` and reinstalls the sandbox, including `--list-tests`, and that breaks a run already going.
- **MariaDB baseline:** `etc/install-config-mysql.php` uses host `db`, root/root and disables `Harbuz_Db`.
  `phpunit.mysql.xml` sets `HARBUZ_DB=0`, so the setup app keeps the core MySQL classes
  (`setup/config/autoload/harbuz.global.php`).
- **Sample data:** both install configs disable the `*SampleData` modules. The tests expect a store without it.
- **Both databases at once:** every start copies the test modules to `app/code/Magento`. By default they are deleted at
  exit, which breaks a run on the other database, so both configs set `TESTS_PARALLEL_RUN=1`. Delete
  `app/code/Magento/TestModule*` after the last run; do not commit them. Two runs on the *same* database are not possible.
- **OpenSearch shards:** the tests leave indices behind, two shards each. At the default limit of 1000 shards per node
  every product save fails (`maximum shards open`), on both databases, and looks like a driver bug. For long or parallel
  runs raise `cluster.max_shards_per_node` and delete the `it_*` indices of the sandbox between runs.
- **GitHub Actions:** two workflows run on a push that changes the Harbuz code, the harness or `composer.lock`:
  - `driver-tests.yml` runs `pg-driver`.
  - `integration-tests.yml` runs `pg-p02` (3,357 test cases, about 30 minutes). To skip it, put `[skip p02]` in the
    message of the last commit of the push.

  Both only list their chunks of test paths. `run-chunks.yml` does the work: one job per chunk and database, then the
  comparison (`.github/scripts/compare-results.py`). It needs the repository secrets `MAGENTO_PUBLIC_KEY` and
  `MAGENTO_PRIVATE_KEY`.

### Reading the results

- The PG server log shows `invalid input syntax for type bigint: ""` for `id > ''` (Zend quotes NULL as `''`). These are first
  attempts: `Sql\EmptyNumberFixer` retries the statement with `0` at the literal PostgreSQL points at, in a savepoint inside
  transactions.
- Fail on MariaDB too, so not driver gaps: `ShipmentDocumentFactoryTest::testCreate`, `OrderTest::testSaveLongNames`.
- After the runs the dev site must be unaffected: `setup:db:status` and a storefront page still work on PG, and the logs
  show `current_database()` = `magento_integration_tests` only.

### Harness files

In `dev/tests/integration/`. Composer does not ship them, so `composer install` keeps them, and `.gitignore` whitelists
them (Magento's own `dev/tests/integration/.gitignore` hides `*.xml` and `etc/*.php`: add those with `git add -f`).

- `phpunit.pgsql.xml`: `phpunit.xml.dist` with the PG bootstrap and install config, plus the
  `HARBUZ_TESTS_DB=pgsql` const.
- `etc/install-config-pgsql.php`: the `postgres` service with user db/db and OpenSearch prefix `it_pgsql`, so the
  dev indices (`m2`) are left alone.
- `framework/bootstrap-pgsql.php`: a copy of the 2.4.9 core bootstrap. It autoloads `Harbuz\TestFramework` and
  uses its Application. Compare it with `bootstrap.php` after a Magento upgrade.
- `framework/Harbuz/TestFramework/`:
  - `Db\Adapter\Pgsql`: the Harbuz adapter plus `TransactionInterface`, for DB isolation.
  - `Db\Pgsql`: cleanup and `pg_dump`/`pg_restore` dumps. It checks the server-side `current_database()` and
    refuses `db`.
  - `Application`: returns `Db\Pgsql`.
- `etc/di/preferences/harbuz.php`: a test framework preference that swaps in the test adapter. The preference is
  on the concrete class `Harbuz\Db\Adapter\Pdo\Pgsql`, because the Harbuz `di.xml` overrides a preference on
  `ConnectionAdapterInterface`.
- `app/code/Harbuz/Db/Test/Integration/ConnectionTest` checks the harness. It asserts the adapter class, the
  `current_database()`, and that a write under `DbIsolation(true)` is rolled back.

## Where to fix a driver gap

**driver** for MySQL semantics that any code can hit (types, coercion, syntax, DDL helpers).
**Install interception** only for one-off SQL in a single patch or tool: a DI preference for the patch class (patches are
built by the object manager), whose `getAliases()` returns the core class so `patch_list` records it. Not a plugin: the
`Interceptor` class name would be recorded. A Harbuz `db_schema.xml` can redefine core columns, and
`Setup/Recurring*.php` runs after every install/upgrade. Setup-app classes (`Installer`, `ConnectionFactory`) are
swapped in `setup/config/autoload/harbuz.global.php`.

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
