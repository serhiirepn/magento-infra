# Magento 2.4.9 on PostgreSQL

Magento Open Source 2.4.9 running on PostgreSQL 17 through the **Harbuz_Db** module
([app/code/Harbuz/Db](app/code/Harbuz/Db)): a PDO PostgreSQL adapter that rewrites MySQL-flavoured SQL, plus a
declarative-schema backend for `setup:install` / `setup:upgrade`. MariaDB stays available, so the same code can run
on either database. Docs: [app/code/Harbuz/docs](app/code/Harbuz/docs).

Environment: DDEV with PHP 8.5, PostgreSQL 17 (`postgres`), MariaDB 12.3 (`db`), OpenSearch and RabbitMQ.

## Fresh install on PostgreSQL

```sh
ddev start
ddev composer install
bin/harbuz-fresh-install --yes
```

This **drops** the PG database `db` and runs `bin/magento setup:install` into it. The script keeps your
`app/etc/env.php` (crypt key, cache and lock settings), renews only `install/date`, and keeps the admin password if
the old database had the admin user. The defaults are admin `admin` / `admin123`, en_US, EUR, Europe/Berlin and
OpenSearch prefix `m2`. You can change them with environment variables; the header of
[bin/harbuz-fresh-install](bin/harbuz-fresh-install) lists them. If the sample data modules are enabled in
`app/etc/config.php`, they are installed too.

## Prepare and switch the database

`app/etc/env.php` keeps both connections, as `db/connection/pgsql` and `db/connection/mysql`.
`bin/harbuz-env` copies one of them to `default` and turns `Harbuz_Db` on or off in `app/etc/config.php`:

```sh
ddev exec bin/harbuz-env use pgsql    # PostgreSQL, Harbuz_Db enabled
ddev exec bin/harbuz-env use mysql    # MariaDB, Harbuz_Db disabled
ddev exec bin/magento setup:db:status # run setup:upgrade if it asks
ddev exec bin/magento indexer:reindex catalogsearch_fulltext
```

Both databases use the same OpenSearch index prefix, so reindex the search after a switch. Switching changes
`app/etc/config.php`, which is tracked in git: commit it only with `Harbuz_Db => 1`.

To fill PostgreSQL from the MariaDB database instead of a fresh install, run on the host:

```sh
bin/harbuz-migrate-mysql-to-pgsql --yes
```

This runs pgloader ([.ddev/pgloader.load](.ddev/pgloader.load)) in Docker, which **replaces** the tables of the PG
database `db`. It then switches to PostgreSQL and runs `setup:upgrade` (which converts the citext columns) and a reindex.
pgloader copies the `inventory_stock_1` view as a table; a fresh install creates it as a view.

## Tests

Stock Magento tests, in the web container (`ddev ssh`); the test DB `magento_integration_tests` must exist on the
server you test:

```sh
cd dev/tests/integration
../../../vendor/bin/phpunit -c phpunit.pgsql.xml        # PostgreSQL
../../../vendor/bin/phpunit -c phpunit.mysql.xml        # MariaDB baseline
```

See [app/code/Harbuz/docs/README.md](app/code/Harbuz/docs/README.md#testing).
