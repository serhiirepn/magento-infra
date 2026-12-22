# Changelog

What `Harbuz_Db` handles, newest first. Open issues are listed in `TODO.md`: when one is fixed, add a row here with its issue number, under
the date of the fix.

## 2026-12-22: test harness for both databases (P0.2)

The stock Magento integration tests run on PostgreSQL and MariaDB with one phpunit config per database, locally and in
GitHub Actions. The sandbox installs on both, and the smoke test (`Harbuz/Db/Test/Integration/ConnectionTest`) passes on
both locally; unit tests 147/147. How to run them: `README.md`, *Testing*. What is left: `TODO.md`.

## 2026-12-22: found by the integration tests

| Construct | Core location | Fix |
|---|---|---|
| A column or number as a condition: `WHERE (entity_id)`, `CASE WHEN a.required AND ...` (`argument of AND must be type boolean`), and a `CASE` with a number in one branch and a condition in the other (`CASE types boolean and integer cannot be matched`) (#4) | async sales grids, shipping report, stock index of bundle products | `ConditionMapper`: the text of the value is compared with a pattern for non-zero numbers; `FunctionMapper::toCaseValues()`: the condition becomes 1 or 0 |
| `LEAST()`/`GREATEST()` with a NULL argument: NULL in MySQL, ignored in PostgreSQL. With `~0` the price index failed for products without a price (`numeric field overflow`) (#22) | price index `BaseFinalPrice` | `FunctionMapper`: `CASE WHEN a IS NULL ... THEN NULL ELSE LEAST(...) END`; arguments that cannot be NULL are not checked |
| Literals over about 8 KB were not recognised (PCRE stack), so their text could be rewritten as SQL | any statement with a long text in it | `Scanner`: possessive patterns |
| `~0` as the largest possible number (`LEAST(price, IFNULL(tier_price, ~0))`): -1 in PostgreSQL, so prices in the index became negative, without an error (#22) | price index `BaseFinalPrice`, `DefaultPrice`; category position `JoinMinimalPosition` | `SyntaxMapper`: `18446744073709551615`. Existing databases need `indexer:reindex catalog_product_price` |
| `a / b` with `b` = 0 (`division by zero`; MySQL returns NULL), and integer division (`COUNT(*) / COUNT(*)` truncated; MySQL returns a decimal) (#20) | catalog rule `IndexBuilder::deleteRatio()`; ratios in reports | `DivisionMapper`: `a / NULLIF((b)::numeric, 0)`; a number as the divisor (`price / 100`) is left as is |
| `''` written to a date column (`invalid input syntax for type timestamp: ""`) (#19) | saving a stock item (`low_stock_date`) | `EmptyNumberFixer`: NULL, for values of INSERT and UPDATE only; a comparison of a date with `''` still fails |
| `GET_LOCK()`/`RELEASE_LOCK()` called directly instead of through the lock manager (`function get_lock(unknown, unknown) does not exist`): placing an order failed | `InventorySales` `AcquireInventoryLock` | preference `Harbuz\Db\Lock\InventoryLock`: the advisory locks of `Lock\Backend\Database`, with the 10 seconds wait of the core class |
| Mixed-case table alias, quoted in `JOIN ... AS "x_testAttribute"` but not in the condition (`missing FROM-clause entry`) (#1) | joins of extension attributes (`JoinProcessor`), e.g. quote and quote items | `SyntaxMapper`: an unquoted alias in front of a column is quoted when the statement declares it quoted |
| `SUM/MAX/MIN/AVG(x)` as a whole operand of a condition, `a = 1 AND SUM(x)` (`argument of AND must be type boolean`) (#3) | MSI stock index with backorders (`IsStockItemSalableCondition\BackordersCondition`) | `FunctionMapper`: `(SUM(x) <> 0)`; not in argument lists, comparisons and `BETWEEN x AND y` |
| Strict `GROUP BY`: `alias.*` of a table whose primary key is not grouped, next to an aggregate (`COUNT(product_super_attribute_id), "entity".* ... GROUP BY main_table.attribute_id`; `join()` without columns adds `entity.*`) | ConfigurableProduct `Model/Attribute/LockValidator` (every attribute delete; found by integration test fixture rollbacks, where it aborted the run) | `aggregateUngroupedStars()`, called by `fixUngroupedColumns()`: the star becomes the table's columns, grouped ones as they are, the others `MIN(col)` or `(ARRAY_AGG(col))[1]` for types without `MIN()` (json, boolean, bytea...). Fixed 2026-12-22, probe `var/harbuz-probe/grouped-star.php` |
| `DROP DATABASE [IF EXISTS] x` / `CREATE DATABASE [IF NOT EXISTS] x` on the connected DB; PostgreSQL cannot drop the open database | `Setup\Model\Installer::cleanupDb()` (`setup:uninstall`, `--cleanup-database`, integration tests with `TESTS_CLEANUP=enabled`) | adapter `translateDatabaseStatement()`: when `x` is `current_database()`, drop/recreate the connection's schema (`schema` option, default `public`) with `CASCADE`; other databases are left alone. Fixed 2026-12-22, verified by the integration test cleanup of `magento_integration_tests` |
| `''` bound for an integer after a reconnect (`invalid input syntax for type integer: ""`, `unnamed portal parameter $1 = ''`): emulated prepares were set only on the first PDO object, so after `closeConnection()` statements were prepared by the server, where `''` is not cast and `EmptyNumberFixer` cannot locate it | any code after a reconnect; found by integration tests (fixture rollback `product_text_attribute_rollback.php` → `Eav ResourceModel Entity\Type`); a failed revert left the following tests erroring | `_connect()` sets `ATTR_EMULATE_PREPARES` on every connection. Fixed 2026-12-22, probe `var/harbuz-probe/reconnect-empty-bind.php` |

## 2026-12-22: fresh `setup:install`

A fresh `setup:install` on PG completes with these fixes, with and without sample data (1559/1559). With `citext` the
sample data matches the MySQL-installed dev DB (2040 products). Probe: `var/harbuz-probe/install-probe.sh`.

| Construct | Core location | Fix |
|---|---|---|
| `CREATE [OR REPLACE] [ALGORITHM=] [DEFINER=] SQL SECURITY INVOKER VIEW` | MSI `CreateLegacyStockStatusView` (fresh install), MSI stock views | `SyntaxMapper`, clauses dropped |
| INSERT leaving out a NOT NULL column without default (`indexer_state.hash_config`); Magento connects with `SQL_MODE=''`, so MySQL stores `''`/0 | `Indexer` recurring (fresh install), any adapter insert | `executeInsert()` adds the implicit values (`getImplicitValues()`); raw `INSERT` text and `INSERT ... SELECT` are not covered |
| Core `DB\SelectFactory` builds `Magento\Framework\DB\Select`, which only accepts the MySQL adapter | `FieldDataConverter` (`ConvertSerializedData` patches) | DI preference → `Harbuz\Db\SelectFactory` |
| `__destruct()` with an open transaction: `trigger_error(E_USER_ERROR)` is a fatal deprecation since PHP 8.4 | any failed setup step | roll back and log, as core 2.4.9 |
| `SET value = value*24` on a text column | customer `AddSecurityTrackingAttributes` | `update()`: `<same column> <op> <number>` on a string column gets `CAST(COALESCE(NULLIF(col,''),'0') AS numeric)` |
| `"..."` string literals (`resource_id = "Magento_Cms::media_gallery"`, `CONCAT_WS(" ", ...)`) | `MediaGalleryUi AddMediaGalleryPermissions`, grouped import `Links` | `SyntaxMapper::mapDoubleQuotedLiterals()`, first step of `_prepareQuery()`: a `"..."` that is empty or has a character outside `[A-Za-z0-9_$]` becomes `'...'` |
| `CREATE TEMPORARY TABLE t (INDEX i USING HASH(...)) ENGINE=... IGNORE (SELECT ...)` | `framework/DB/TemporaryTableService` (URL rewrite maps: category/product save, sample data) | preference `Harbuz\Db\TemporaryTableService`: empty table from the select, PK and btree indexes (names prefixed with the table: index names are unique per schema), `INSERT ... ON CONFLICT DO NOTHING` = `IGNORE` |
| `sku IN (?)` with lowercased SKUs; MySQL `_ci` collations match, PostgreSQL did not | `CatalogImportExport Import/Product::saveProductEntity()` (every CSV product import; ConfigurableSampleData: only 146 of 2040 products complete) | `citext` on the case-insensitive columns, see the section on `citext` below |
| Fraction written to an integer column (`rating_option_vote_aggregated.percent = '66.666666666667'`); MySQL rounds | review aggregation (ReviewSampleData), any adapter insert/update | `executeInsert()`/`update()` round fractional strings and floats for integer columns (half away from zero) |

## 2026-12-22: case-insensitive columns (`citext`)

Split out of P0.1 on 2026-10-23. **Decision 2026-12-22: `citext`**, implemented for the candidate columns below.
Recorded in the 01-foundation Decisions log.

Implementation: `Harbuz\Db\Setup\Declaration\Schema\CaseInsensitiveColumns`, list in `etc/di.xml` (`table.column`,
or `*.column` for every table; now `*.sku` (12 tables) plus `customer_entity.email`, `admin_user.email`,
`admin_user.username`, `newsletter_subscriber.subscriber_email`, `url_rewrite.request_path`, `salesrule_coupon.code`,
`store.code`, `store_group.code`, `store_website.code`). `SqlBuilder::getColumnType()` declares a listed varchar as
`citext`; `describeTable()` reports `citext` as `varchar` (`PG_TYPE` = `citext`) so core keeps treating it as a string;
the reader maps it back to `varchar`, the comparator compares it by its type in the database
(`SqlBuilder::getStoredColumnType()`), and the writer runs `CREATE EXTENSION IF NOT EXISTS citext` and drops/recreates
the views that read a converted column (`ALTER COLUMN TYPE` fails otherwise; MSI `inventory_stock_*` read `sku`).
Taking a column off the list converts it back to its declared `varchar(n)`.

Verified 2026-12-22: fresh install with sample data (2040 products, identical row counts to the MySQL-installed dev
DB in 19 tables); `setup:upgrade` of a `db` clone converts 21 columns and a second run changes nothing; view
recreation tested by reverting `catalog_product_entity.sku` under the `inventory_stock_1` view.

Accepted differences from MySQL that remain: the declared length is not enforced (citext has none; the application validates
SKU/email lengths); accent-insensitivity of `unicode_ci` is not reproduced; columns not on the list stay
case-sensitive (e.g. `sales_order.customer_email`, `customer_grid_flat.email`). Upgrading an existing DB fails on
case-variant duplicates in a unique key (the error names the key); find them first with e.g.
`SELECT lower(sku), count(*) FROM catalog_product_entity GROUP BY 1 HAVING count(*) > 1`.

### Background

MySQL `_ci` collations make comparisons, joins, grouping and unique keys case-insensitive, and core relies on it:
`sku IN (?)` lookups followed by `strtolower($sku)` maps in PHP (catalog import `SkuProcessor`, `Import/Product`,
`StatusProcessor`, `Catalog/Model/ResourceModel/Product`, `Quote/Model/Cart/ProductReader`,
`GetProductTypesBySkus`), `subscriber_email = ?` (newsletter), `email IN (?)` (customer import), `request_path = ?`
(`UrlRewrite DbStorage`). Nothing lowercases emails on save. Without `citext`, `Foo@x.com` and `foo@x.com` are
different customers on PostgreSQL and `abc` does not find `ABC`.

Candidate columns: `customer_entity.email`, `admin_user.email`, `admin_user.username`,
`newsletter_subscriber.subscriber_email`, `url_rewrite.request_path`, `salesrule_coupon.code`,
`store.code`, `store_website.code`, and `sku` in every table that joins on it (`catalog_product_entity`,
`inventory_source_item`, `inventory_reservation`, `sales_order_item`, ...); joins only stay case-insensitive when
both sides are.

| Option | Verdict |
|---|---|
| ICU nondeterministic collation (`und-u-ks-level2`) | Rejected: on PG 17.11 `LIKE` and `ILIKE` fail ("nondeterministic collations are not supported"), including the adapter's `CAST(x AS TEXT) ILIKE ?`; PG 18 adds `LIKE` only |
| `lower(col)` unique index + `lower(col) = lower(?)` queries | Only works if every query, join and `GROUP BY` is rewritten (preferences or adapter predicate rewriting); the index alone makes lookups miss and inserts fail as duplicates. Good for queries Harbuz owns |
| Application-side normalization (preferences, lowercasing on save) | Same coverage problem; cannot enforce uniqueness under concurrency; lowercasing SKUs changes displayed data. Useful only as a complement (e.g. lowercase emails on save) |
| `citext` on the candidate columns | **Recommended.** Comparisons, `LIKE`, joins, grouping and unique keys behave like `_ci` with no query changes (accent-insensitivity of `unicode_ci` is not reproduced). Needs: `describeTable()`/comparator mapping `citext` → `varchar` so `setup:upgrade` does not revert it, a migration with a case-variant duplicate check, benchmark of index lookups (P0.3); if slow, add `lower(col::text)` indexes for Harbuz-owned queries |

## 2026-11-08: Magento 2.4.9, reindex and `setup:upgrade`

Verified on `db_pgtest`: `setup:upgrade` completes, a full `indexer:reindex` rebuilds all 14 indexers, and
`setup:db:status` is up to date afterwards (`var/harbuz-probe/reindex-clone.sh`).

| Construct | Core location | Fix |
|---|---|---|
| Strict `GROUP BY`: ungrouped columns next to an aggregate in one expression (`COALESCE(CASE WHEN cisi.qty > 0 ... ELSE MAX(cisi.is_in_stock) END)`, bundle `CASE WHEN group_type = 0 THEN MIN(price) ...`) | stock indexer `DefaultStock`, bundle price indexer | `Sql\UngroupedReferenceWrapper`, called by `fixUngroupedColumns()`: column references outside aggregates are wrapped in `MIN()`; unqualified names only when they are columns of an inspected FROM table. Constants (`NULL AS price`) are no longer wrapped: `MIN(NULL)` is text |
| Strict `GROUP BY` in selects rendered as text (`"EXISTS (" . $select->assemble() . ")"`, `insertFromSelect()`) | catalog search bundle option availability (`BundleChildStockStatusModifier`), every indexer `INSERT ... SELECT` | the select fixups moved from `_prepareQuery()` to `Harbuz\Db\Select::assemble()` (`Pgsql::prepareSelect()`), so every rendering gets them |
| `GROUP BY alias` where the alias is not a column of the FROM tables | category products indexer (`GROUP BY visibility`) | the aliased column is grouped and left as is; when the name is also a FROM column (`e.entity_id AS parent_id ... GROUP BY parent_id`), both databases group by the column, so the aliased one is aggregated |
| Condition selected as a column, compared with a number (`(MAX(a) = 1 AND ...) AS is_available ... WHERE is_available = 1`) | catalog search bundle option availability | `castConditionColumns()`: `CAST((...) AS INTEGER)`, as MySQL returns 1 / 0; `FunctionMapper::isCondition()` looks through enclosing parentheses |
| `ROUND(double precision, int)` | price indexer | `FunctionMapper`, `ROUND((x)::numeric, d)` |
| EAV value `UNION` cast to text although all branches are int | product EAV indexer (`Indexer\Eav\Source`, inserted into an integer column) | `UnionValueCaster` casts only when the branches read value tables of different types |
| `CREATE TABLE ... LIKE` loses the table comment (`setup:db:status` reports catalogrule tables changed after each catalog rule reindex) | catalog rule `IndexerTableSwapper` | the comment is copied in the generated `DO` block |
| Setup application connects through the MySQL adapter (`SQLSTATE[HY000] [2002] Connection refused`) | `Setup\Module\ConnectionFactory`, `Setup\Validator\DbValidator` | `setup/config/autoload/harbuz.global.php`. Magento 2.4.9 replaced laminas-mvc by `Framework\Setup\Mvc\MvcApplication`, which no longer applies `service_manager` from autoload files; the classes are now swapped by Laminas Di type aliases (`dependencies.auto.types`), which still read the merged config. Fixed 2026-11-08, verified with `setup:upgrade` on `db_pgtest` |

## 2026-10-23: driver hardening (P0.1)

Verified through the adapter against PostgreSQL (`var/harbuz-probe/values.php`: results compared with MySQL semantics;
DML and DDL on temporary tables or rolled back).

| Construct | Core location | Fix |
|---|---|---|
| `UTC_TIMESTAMP()`, `UTC_DATE()`, `INTERVAL n UNIT` outside `DATE_ADD` | cron `Schedule`, `ProcessCronQueueObserver` | `FunctionMapper`; amount may be a number, placeholder or column |
| `CURRENT_TIMESTAMP()` etc. with empty parentheses | `ImportExport Import/Data` | `FunctionMapper`, keyword without parentheses |
| `TIMESTAMPDIFF`, `TIMESTAMPADD`, `TIMEDIFF`, `TIME_TO_SEC`, `STR_TO_DATE` | `DB\Helper::getDateDiff()`, `ImportExport Import/Data`, `CleanExpiredOrders`, data exporter | `FunctionMapper` |
| `JSON_EXTRACT(doc, '$.a[0].b')` | `CleanupReservations` | `FunctionMapper`, jsonb `#>` (simple paths only) |
| `INSTR` | wishlist collection | `FunctionMapper`, `STRPOS`, boolean in condition context |
| `CAST(x AS SIGNED/UNSIGNED)` | EAV collection sort | `FunctionMapper`, leading integer of the text or 0 (a decimal is truncated, MySQL rounds) |
| `[NOT] REGEXP`/`RLIKE` | `Data\Tree\Dbp`, config re-encryptor, payment encryption update, media gallery, fixtures | `SyntaxMapper`, `~*`/`!~*` (left operand must be text) |
| `USE/FORCE/IGNORE INDEX (...)` | bundle price indexer, catalog search collection | `SyntaxMapper`, dropped |
| `UPDATE/DELETE ... [ORDER BY] LIMIT n` | `SessionIDColumnCleanUp` (customer, security) | `SyntaxMapper`, rows chosen by `ctid` subquery |
| `ANALYZE/OPTIMIZE TABLE` | data exporter `BatchTable`, `GenerateFixturesCommand` | `SyntaxMapper`, `ANALYZE` (no `VACUUM`: not allowed in a transaction) |
| `SHOW [SESSION/GLOBAL] VARIABLES [LIKE ...]` | import helper (`max_allowed_packet`), fixture `AutoIncrement` | adapter, from `MYSQL_SYSTEM_VARIABLES`; `max_allowed_packet` = 1 MB because the adapter does not chunk multi-row INSERTs below the 65535-parameter limit |
| `Ddl\Sequence` MySQL DDL | sales sequence `Builder` (new store / website) | preference `Harbuz\Db\Ddl\Sequence`, identity column |
| `SHOW TRIGGERS [LIKE]`, `SHOW CREATE TRIGGER`, `DROP TRIGGER [IF EXISTS] name` (no `ON`) | catalog rule `IndexerTableSwapper`, `UpdateMultiselectAttributesBackendTypes` patch | adapter; `SHOW TRIGGERS` reports `table.trigger` because PG trigger names are unique per table only (pgloader's `on_update_current_timestamp` exists on many tables); an ambiguous unqualified name is an error; `DROP` keeps the trigger function so the saved `pg_get_triggerdef()` statement can be re-run. Verified with a full `catalogrule_rule` reindex on `db_pgtest`: tables swapped, mview triggers restored |
| `CREATE [TEMPORARY] TABLE [IF NOT EXISTS] new LIKE old` | catalog rule `IndexerTableSwapper` | adapter, `(LIKE old INCLUDING ALL)`; serial columns of the copy become identity columns with their own sequence, otherwise dropping the old table fails |
| `GET_LOCK`/`RELEASE_LOCK`/`IS_USED_LOCK` | `Lock\Backend\Database` | preference, advisory locks (P0.8) |

Checklist of Phase 0. What is left of it is in `TODO.md` (*Not covered or not checked*):

| Item | Status | Where |
|---|---|---|
| Identifier quoting, reserved words | Done: backticks → `"..."`, reserved words used as aliases are quoted | `Pgsql::translateIdentifiers()`, `RESERVED_WORDS` |
| `insertOnDuplicate()` → `ON CONFLICT` | Done, conflict target from PK/unique covered by the columns; raw `ON DUPLICATE KEY UPDATE` and `INSERT IGNORE` text translated too | `insertOnDuplicate()`, `translateOnDuplicateKeyUpdate()`, `translateInsertIgnore()` |
| `GROUP_CONCAT`, `FIND_IN_SET`, `IFNULL`, `IF`, `FIELD`, date functions | Done | `Sql\FunctionMapper` |
| `AUTO_INCREMENT` → identity, `LAST_INSERT_ID` | Done for adapter DDL and `lastInsertId()`; **not** for raw DDL text (see `Ddl\Sequence`) | `getColumnSpec()`, `lastInsertId()` |
| Unsigned ints | Done: widened (pgloader for existing data, `translateMysqlType()` for DDL) | |
| Zero dates | Done in declarative schema only; **zero-date values bound at runtime fail** | `Setup/Declaration/Schema/Db/SqlBuilder` |
| Case-insensitive comparisons | `like`/`nlike`/`regexp` conditions are case-insensitive (`ILIKE`); `=` and unique keys: `citext` on the listed columns (decided 2026-12-22, see above) | `prepareSqlCondition()`, `CaseInsensitiveColumns` |
| Transactional DDL | Statements run in savepoints; setup code relying on implicit commits not audited | `runInSavepoint()` |

Core classes replaced before this check: `SqlVersionProvider` (`SHOW variables`), `Setup\Validator\DbValidator`
(`SHOW TABLES`, `LOCK TABLES`), `Mview\TriggerCleaner` (`information_schema.TRIGGERS`). `Framework\DB\Adapter\Pdo\Mysql`
and the Zend/Laminas MySQL adapters are not loaded.
