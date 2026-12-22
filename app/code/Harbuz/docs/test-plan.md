# Test plan: Magento tests on MariaDB and PostgreSQL (P0.2)

Roadmap task **P0.2** (`roadmap/01-foundation.md`) is to run `setup:install` and the integration suites on both
databases, so that driver gaps show up as test failures. MariaDB is the baseline. Failures that happen only on
PostgreSQL are recorded in `driver-gaps.md`.

## Scope

| Kind | Coverage | Databases |
|------|----------|-----------|
| Unit | `Harbuz/Db/Test/Unit` (the Sql rewriters and other units) | none (runs once) |
| Integration | `testsuite/Magento/{Catalog,CatalogSearch,CatalogRule,Sales}`, `vendor/magento/module-inventory*/Test/Integration`, `app/code/Harbuz/*/Test/Integration` | MariaDB, PostgreSQL |
| API-functional | REST `Catalog, Sales, Quote`, GraphQL `Catalog, Quote` | MariaDB, PostgreSQL (later step) |

MFTF is out of scope. "MySQL" means the DDEV MariaDB 12.3 service `db`, with Harbuz_Db disabled.

## Running

The stock Magento tests run with plain phpunit, with one phpunit config per database:

```
ddev ssh
cd dev/tests/integration
../../../vendor/bin/phpunit -c phpunit.pgsql.xml [--filter X] [path]   # PostgreSQL (Harbuz_Db)
../../../vendor/bin/phpunit -c phpunit.mysql.xml [--filter X] [path]   # MariaDB baseline (core adapter)
```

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
- **Test DB:** `magento_integration_tests`, created once with `CREATE DATABASE`. The sandbox lives in
  `tmp/sandbox-*` and is kept between runs.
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
- **GitHub Actions:** `.github/workflows/integration-tests.yml` runs `pg-p02` (3,357 test cases) on both databases, one
  job per module chunk, and compares the results (`.github/scripts/compare-results.py`). It needs the repository secrets
  `MAGENTO_PUBLIC_KEY` and `MAGENTO_PRIVATE_KEY`.

## How it works

All files are in `dev/tests/integration/`. Composer only overwrites the files it ships (the `.dist` files and the
core framework), so these survive `composer install`. They are tracked through the `.gitignore` whitelist.
Magento's own `dev/tests/integration/.gitignore` hides `*.xml` and `etc/*.php`, so those two are added with
`git add -f`.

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

## Steps

Status 2026-12-22: steps 1 and 2 done (unit 92/92; smoke 3/3 on both DBs); step 3: the sandbox installs on PG, and
the first gap the runs found (`cleanupDb()` dropping the connected DB) is fixed; step 4 running (full default
suite on PG, log `var/log/it-pgsql-full.log`, JUnit `var/log/it-pgsql.junit.xml`).


1. Unit run.
2. Smoke run per DB (path `../../../app/code/Harbuz/Db/Test/Integration`): the sandbox installs and `ConnectionTest` passes.
3. Fix whatever blocks the PG sandbox install in Harbuz_Db, and add each fix to the *fixed* list in
   `driver-gaps.md`. A design decision stops the work and goes to the user.
4. Full integration runs on both DBs. Record pass, fail and error counts per suite and DB in `test-runs/<date>.md`.
   Group the PG-only failures in `driver-gaps.md` (open). Those failures are logged, not fixed, in P0.2.
5. API-functional:
   - `WebApiApplication` installs into the real `app/etc`: back up `env.php` and `config.php` first and restore
     them afterwards.
   - It needs `TESTS_BASE_URL` reachable from the web container.
6. Add a "Testing" section to `environment.md`. Add a dated P0.2 entry to the roadmap Decisions log. The roadmap
   files are read-only: `chmod u+w` for the agreed edit only, then back. Tick P0.2 only if the acceptance criteria
   hold.

## Verification

- The dev site is unaffected: `setup:db:status` and a storefront page still work on PG after the runs.
- The logs show `current_database()` = `magento_integration_tests` only.
