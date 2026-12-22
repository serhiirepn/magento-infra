# TODO

Open work. Known driver gaps are [GitHub issues](https://github.com/serhiirepn/magento-infra/issues), which hold the
details; this file lists them and what is not an issue yet. When a gap is fixed, close its issue, remove its line here and
add a row to `CHANGELOG.md`.

## Left of P0.2 (tests on both databases)

- [ ] Finish `pg-p02` on MariaDB and PostgreSQL and compare. Record the counts per suite and database in
  `test-runs/<date>.md` and update the issues below. P0.2 logs PG-only failures; it does not have to fix them.
- [ ] Get the GitHub Actions run through: the first run stopped at the PostgreSQL smoke test (2026-12-22).
- [ ] API-functional tests on both databases: REST `Catalog, Sales, Quote`, GraphQL `Catalog, Quote`.
  `WebApiApplication` installs into the real `app/etc`: back up `env.php` and `config.php` first and restore them
  afterwards. `TESTS_BASE_URL` must be reachable from the web container.
- [ ] Add a dated P0.2 entry to the Decisions log in `roadmap/01-foundation.md`. Tick P0.2 only if its acceptance
  criteria hold.

## Driver gaps

Found by the integration tests (#6 and #7 are the next to be fixed):

- [#2](https://github.com/serhiirepn/magento-infra/issues/2) GROUP BY: additional_table.attribute_id is selected but not grouped
- [#4](https://github.com/serhiirepn/magento-infra/issues/4) A number used as a condition: WHERE (entity_id)
- [#5](https://github.com/serhiirepn/magento-infra/issues/5) Double-quoted string literal is read as an identifier
- [#6](https://github.com/serhiirepn/magento-infra/issues/6) GROUP BY: aggregate next to a plain column without any GROUP BY
- [#7](https://github.com/serhiirepn/magento-infra/issues/7) GROUP BY: expression in ORDER BY is not grouped
- [#8](https://github.com/serhiirepn/magento-infra/issues/8) Select alias used in HAVING
- [#9](https://github.com/serhiirepn/magento-infra/issues/9) Backslash-escaped quote in a string literal
- [#10](https://github.com/serhiirepn/magento-infra/issues/10) Text value assigned to a smallint column in the flat product index
- [#11](https://github.com/serhiirepn/magento-infra/issues/11) NULL written to NOT NULL column product_price in the bestsellers report
- [#12](https://github.com/serhiirepn/magento-infra/issues/12) Text that is not a number compared with an integer column
- [#19](https://github.com/serhiirepn/magento-infra/issues/19) Empty text written to a date column
- [#20](https://github.com/serhiirepn/magento-infra/issues/20) Catalog rule indexer: division by zero when the index table is empty
- [#21](https://github.com/serhiirepn/magento-infra/issues/21) GROUP BY: unqualified column is ambiguous in the configurable product price index

Found by the scan of the core code:

- [#13](https://github.com/serhiirepn/magento-infra/issues/13) MATCH ... AGAINST in the admin grid keyword search
- [#14](https://github.com/serhiirepn/magento-infra/issues/14) MATCH ... AGAINST in boolean mode when a CMS block is deleted
- [#15](https://github.com/serhiirepn/magento-infra/issues/15) MySQL user variables (@var :=) in the bestsellers report
- [#16](https://github.com/serhiirepn/magento-infra/issues/16) Zero date 0000-00-00 00:00:00 bound as a value
- [#17](https://github.com/serhiirepn/magento-infra/issues/17) SHOW CREATE, SHOW FULL TABLES and LOCK TABLES in module-backup

Migration with pgloader:

- [#18](https://github.com/serhiirepn/magento-infra/issues/18) pgloader migrates the view inventory_stock_1 as a table

## Failures with an unclear cause

From the `pg-p02` runs (`README.md`, *Testing*), interim: 8 of 23 chunks have finished on both databases. Tests = PG test
cases that fail this way. "Yes" = they pass on MariaDB; "pending" = not run there yet. Each becomes an issue once its cause is
known.

| # | Symptom | Where | Tests | Passes on MariaDB |
|---|---|---|---|---|
| U1 | Minimal price differs from the expected one; the server logs `division by zero` (MySQL returns NULL), connection not confirmed | `ProductPriceTest` and others | 6 | yes |
| U3 | `null does not match expected type "array"`; perhaps a result of #3 (fixed), not rerun yet | `InventorySales` `GetStockItemData` | 13 | pending |
| U4 | `current transaction is aborted`: an earlier error in the same transaction that was not in a savepoint | catalog controllers | 5 | yes |
| U5 | SKU with a trailing space (`"simple "`) not found; MySQL ignores trailing spaces when comparing | `ProductRepositoryTest` | 1 | yes |
| U6 | `duplicate key ... URL_REWRITE_REQUEST_PATH_STORE_ID` | `Product\UrlTest` | 1 | yes |

Another 18 or so failures (counts that differ, fixtures that cannot be applied) are not analysed yet.

## Not covered or not checked

- `AUTO_INCREMENT` in raw DDL text is not translated (adapter DDL is). Next: translate in `SyntaxMapper` once something needs it.
- A raw `INSERT` or `INSERT ... SELECT` that leaves out a NOT NULL column gets no implicit value (`insert()` and the like do). Next: find callers with the integration tests.
- Setup code that relies on the implicit commits of MySQL DDL. Next: audit.
- Raw SQL in `.phtml`, DB-stored SQL and third-party modules; SQL built from `Select` parts that a text search does not find. Next: scan; the integration tests bring up the last group.
