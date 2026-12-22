# TODO

Open work. Known driver gaps are [GitHub issues](https://github.com/serhiirepn/magento-infra/issues), which hold the
details; this file lists them and what is not an issue yet. When a gap is fixed, close its issue, remove its line here and
add a row to `CHANGELOG.md`.

## Left of P0.2 (tests on both databases)

- [ ] Get one `pg-p02` run in which every chunk runs on both databases. In the newest run the PostgreSQL job of
  `catalog-other` did not start (Docker error on the GitHub runner). Results: `test-runs/2026-12-22.md`. P0.2 logs PG-only
  failures; it does not have to fix them.
- [ ] API-functional tests on both databases: REST `Catalog, Sales, Quote`, GraphQL `Catalog, Quote`.
  `WebApiApplication` installs into the real `app/etc`: back up `env.php` and `config.php` first and restore them
  afterwards. `TESTS_BASE_URL` must be reachable from the web container.
- [ ] Add a dated P0.2 entry to the Decisions log in `roadmap/01-foundation.md`. Tick P0.2 only if its acceptance
  criteria hold.

## Driver gaps

Found by the integration tests (#6 and #7 are the next to be fixed):

- [#2](https://github.com/serhiirepn/magento-infra/issues/2) GROUP BY: additional_table.attribute_id is selected but not grouped
- [#5](https://github.com/serhiirepn/magento-infra/issues/5) Double-quoted string literal is read as an identifier
- [#6](https://github.com/serhiirepn/magento-infra/issues/6) GROUP BY: aggregate next to a plain column without any GROUP BY
- [#7](https://github.com/serhiirepn/magento-infra/issues/7) GROUP BY: expression in ORDER BY is not grouped
- [#8](https://github.com/serhiirepn/magento-infra/issues/8) Select alias used in HAVING
- [#9](https://github.com/serhiirepn/magento-infra/issues/9) Backslash-escaped quote in a string literal
- [#10](https://github.com/serhiirepn/magento-infra/issues/10) Text value assigned to a smallint column in the flat product index
- [#11](https://github.com/serhiirepn/magento-infra/issues/11) NULL written to NOT NULL column product_price in the bestsellers report
- [#12](https://github.com/serhiirepn/magento-infra/issues/12) Text that is not a number compared with an integer column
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

From the [`pg-p02` run of 04559d2df](https://github.com/serhiirepn/magento-infra/actions/runs/51156823372) (2026-12-22):
119 tests fail only on PostgreSQL. 62 of them belong to the issues above, the other 57 are listed here. Each becomes an issue
once its cause is known. All of them pass on MariaDB.

| # | Symptom | Where | Tests |
|---|---|---|---|
| U4 | `current transaction is aborted`: an earlier error in the same transaction that was not in a savepoint | admin category `AddTest`, `Adminhtml\ProductTest` | 3 |
| U5 | SKU with a trailing space (`"simple "`) not found; MySQL ignores trailing spaces when comparing | `ProductRepositoryTest` | 1 |
| U6 | `duplicate key ... URL_REWRITE_REQUEST_PATH_STORE_ID` | `Product\UrlTest` | 1 |
| U7 | Rows in another order than expected: the query has no `ORDER BY`. The data is correct. These tests can pass in one run and fail in the next | `CollectionTest::testAddPriceData*`, `InventorySalesAdminUi` (stock ids, salable quantity) | 5 |
| U8 | Configurable products are missing from the product list; perhaps they have no price index because of #21 | `ListProduct\SortingTest` in Catalog and InventoryCatalog | 8 |
| U9 | Sorted by stock quantity, `SKU-5` and `SKU-2` come first instead of near the end; perhaps NULLs, which PostgreSQL puts first in descending order | `AddSortByStockQtyToCollectionTest` | 6 |
| U10 | The distance filter of in-store pickup finds no locations; perhaps the geo name import (#9) | `DistanceFilterOfflineTest` | 7 |
| U11 | `URL key for specified store already exists`, wrong category counts | `Indexer\Category\ProductTest`, `Indexer\FlatTest` | 6 |
| U12 | Wrong quantity or reservation after a sale | `InventorySales` `ReservationPlacing*Test`, `DecrementQtyForMultipleSourceItemTest` | 4 |
| U13 | Order grids keep old values after an update (times, status); the times have microseconds | `Sales` `GridTest::testRefreshBySchedule`, `GridAsyncInsertTest` | 3 |
| U14 | Multiselect index has 9 rows instead of 3 | `Indexer\Eav\SourceTest` | 2 |
| U15 | `relation "catalog_product_flat_1" does not exist` | `Product\Flat\Action` `RelationTest`, `RowsTest` | 2 |
| U16 | `ON CONFLICT DO UPDATE command cannot affect row a second time` | `SourceDeductionForVirtualProductsOnMultiStockTest` | 2 |
| U17 | One test each, not analysed | `CollectionTest::testSetVisibility`, `AssignStatusToProductTest`, `Order\Grid\CollectionTest`, `FulltextFilterPluginTest`, `Attribute\Entity\AttributeTest`, `WebsiteAttributesSynchronizerTest`, `PlaceOrderOnAdditionalStockTest` | 7 |

`catalog-other` had 5 more failures in the run before: 3 of #5 and 2 with `max(): Argument #1 ($value) must contain at least
one element` (`LimitTotalNumberOfProductsTest`).

From the [`pg-driver` run](https://github.com/serhiirepn/magento-infra/actions/runs/51156823253) of the same commit: 18 tests
fail only on PostgreSQL. None has an issue yet.

| # | Symptom | Where | Tests |
|---|---|---|---|
| D1 | `Undefined array key 1` in `Pgsql::insertArray()` with two columns: a bug in our driver | `InterfaceTest` | 1 |
| D2 | `function is_used_lock(unknown) does not exist` | `Lock\Backend\DatabaseTest` | 2 |
| D3 | A missing table gives a syntax error instead of `TableNotFoundException` | `Setup` `DataSetupTest` | 2 |
| D4 | `Connection refused`: probably connects to MySQL, a matter of the test setup | `ProfilerTest` | 5 |
| D5 | `main_table.attribute_id` is selected but not grouped; perhaps the same cause as #2 | `Entity\Attribute\CollectionTest` | 1 |
| D6 | Fixture generators fail, products not found | `GenerateFixturesCommandTest`, `FixtureModelTest`, `ProductGeneratorTest` | 3 |
| D7 | Attributes in another order (as U7); `Eav\Model\ConfigTest::testGetAttributes` fails now and then for the same reason | `AttributeLoaderTest` | 1 |
| D8 | One test each, not analysed | `MysqlTest` (expression as column default), `MultipleSelectTest`, `WhitelistDeclarationTest` | 3 |

## Not covered or not checked

- `AUTO_INCREMENT` in raw DDL text is not translated (adapter DDL is). Next: translate in `SyntaxMapper` once something needs it.
- A raw `INSERT` or `INSERT ... SELECT` that leaves out a NOT NULL column gets no implicit value (`insert()` and the like do). Next: find callers with the integration tests.
- Setup code that relies on the implicit commits of MySQL DDL. Next: audit.
- Raw SQL in `.phtml`, DB-stored SQL and third-party modules; SQL built from `Select` parts that a text search does not find. Next: scan; the integration tests bring up the last group.
