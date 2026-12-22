# Driver gaps (P0.1)

Status of the Phase 0 driver hardening checklist and the MySQL-only SQL in Magento core that
`Harbuz\Db\Adapter\Pdo\Pgsql` does not handle yet.

Checked on 2026-10-23 against `vendor/magento` (Magento 2.4, PostgreSQL 17). Every "fails" below was
reproduced through the adapter with `EXPLAIN` (probe scripts in `var/harbuz-probe/`); DDL was run inside a
rolled-back transaction.

## Checklist

| Item | Status | Where |
|---|---|---|
| Identifier quoting, reserved words | Done: backticks → `"..."`, reserved words used as aliases are quoted | `Pgsql::translateIdentifiers()`, `RESERVED_WORDS` |
| `insertOnDuplicate()` → `ON CONFLICT` | Done, conflict target from PK/unique covered by the columns; raw `ON DUPLICATE KEY UPDATE` and `INSERT IGNORE` text translated too | `insertOnDuplicate()`, `translateOnDuplicateKeyUpdate()`, `translateInsertIgnore()` |
| `GROUP_CONCAT`, `FIND_IN_SET`, `IFNULL`, `IF`, `FIELD`, date functions | Done | `Sql\FunctionMapper` |
| `AUTO_INCREMENT` → identity, `LAST_INSERT_ID` | Done for adapter DDL and `lastInsertId()`; **not** for raw DDL text (see `Ddl\Sequence`) | `getColumnSpec()`, `lastInsertId()` |
| Unsigned ints | Done: widened (pgloader for existing data, `translateMysqlType()` for DDL) | |
| Zero dates | Done in declarative schema only; **zero-date values bound at runtime fail** | `Setup/Declaration/Schema/Db/SqlBuilder` |
| Case-insensitive comparisons | `like`/`nlike`/`regexp` conditions are case-insensitive (`ILIKE`); `=` and unique keys: `citext` on the listed columns (decided 2026-12-22, see below) | `prepareSqlCondition()`, `CaseInsensitiveColumns` |
| Transactional DDL | Statements run in savepoints; setup code relying on implicit commits not audited | `runInSavepoint()` |

## Case-insensitive columns (decided 2026-12-22: `citext`)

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

Differences from MySQL that remain: the declared length is not enforced (citext has none; the application validates
SKU/email lengths); accent-insensitivity of `unicode_ci` is not reproduced; columns not on the list stay
case-sensitive (e.g. `sales_order.customer_email`, `customer_grid_flat.email`). Upgrading an existing DB fails on
case-variant duplicates in a unique key (the error names the key); find them first with e.g.
`SELECT lower(sku), count(*) FROM catalog_product_entity GROUP BY 1 HAVING count(*) > 1`.

Background:

MySQL `_ci` collations make comparisons, joins, grouping and unique keys case-insensitive, and core relies on it:
`sku IN (?)` lookups followed by `strtolower($sku)` maps in PHP (catalog import `SkuProcessor`, `Import/Product`,
`StatusProcessor`, `Catalog/Model/ResourceModel/Product`, `Quote/Model/Cart/ProductReader`,
`GetProductTypesBySkus`), `subscriber_email = ?` (newsletter), `email IN (?)` (customer import), `request_path = ?`
(`UrlRewrite DbStorage`). Nothing lowercases emails on save. On PostgreSQL today `Foo@x.com` and `foo@x.com` are
different customers and `abc` does not find `ABC`.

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

## Core offenders not handled

Already handled by an override before this check and therefore not listed:
`SqlVersionProvider` (`SHOW variables`),
`Setup\Validator\DbValidator` (`SHOW TABLES`, `LOCK TABLES`), `Mview\TriggerCleaner` (`information_schema.TRIGGERS`).
`Framework\DB\Adapter\Pdo\Mysql` and the Zend/Laminas MySQL adapters are not loaded.

Impact: **high** = hit by cron, indexers, admin grids or a fresh `setup:install`; **medium** = a specific feature;
**low** = deprecated or optional module.

| Construct | Location | Reached by | Impact | Suggested fix |
|---|---|---|---|---|
| `MATCH(...) AGAINST(?)` | `framework/View/Element/UiComponent/DataProvider/FulltextFilter.php:107` | keyword search in every admin grid | high | plugin on `FulltextFilter::apply()` → `to_tsvector(...) @@ plainto_tsquery(?)` (needs matching GIN indexes, see `getFullTextIndexColumns()`) |
| `MATCH ... AGAINST` (boolean mode) | `module-cms/Model/ResourceModel/Page/Query/PageIdsList.php:64-76` | deleting a CMS block | medium | same as above, or `ILIKE` |
| `@var :=` user variables, `SET @a = ...` | `module-reports/Model/ResourceModel/Helper.php:101-115` | bestsellers report refresh | medium | preference using `ROW_NUMBER() OVER (PARTITION BY store_id, period ...)` |
| `'0000-00-00 00:00:00'` bound as a value | `module-sales/Model/ResourceModel/AbstractGrid.php:97` | async grid indexing with an empty grid | medium | map zero dates to `-infinity`/`NULL` in `_prepareQuery()` binds |
| `SHOW CREATE TABLE/VIEW/TRIGGER`, `SHOW FULL TABLES`, `LOCK TABLES` | `module-backup/...` | backups (deprecated module) | low | leave disabled |

## Open: found by a fresh `setup:install` (2026-12-22)

A fresh install on PG (`var/harbuz-probe/install-probe.sh`: sandbox `etc`/`var`, DB `harbuz_install_probe`)
completes, with sample data too (2026-12-22). Still open:

| Construct | Location | Reached by | Fix layer | Suggested fix |
|---|---|---|---|---|
| `media_type="image"` (double-quoted literal that looks like an identifier) | `setup/src/.../Fixtures/ImagesFixture.php:483` | `setup:performance:generate-fixtures` (P0.3) | install interception | preference for the fixture; the generic rule cannot tell it from an identifier |
| Views migrated as tables by pgloader: `inventory_stock_1` became a table holding a stale copy (a view on a fresh install; `db` has been a fresh install since 2026-12-22) | `.ddev/pgloader.load` | MSI salable quantity on a pgloader-migrated DB | migration | recreate the MSI stock views (`CreateLegacyStockStatusView`, `ViewBuilder`) after pgloader |
| `cleanupDb()`: `DROP DATABASE` of the connected DB | `Setup\Model\Installer` (`--cleanup-database`) | integration test sandboxes if run with cleanup | setup app (Laminas Di alias, as `harbuz.global.php`) | reconnect to `postgres` first, or `DROP SCHEMA public CASCADE` |

`''` compared with a number (`id > ''`; Zend quotes NULL as `''`, e.g. `BatchIterator` after the last batch) is
**not** open: `Sql\EmptyNumberFixer` retries the statement with `0` at the literal PostgreSQL points at (in a savepoint
inside transactions). The first attempt is logged by the server as an `ERROR`, so these lines in `docker logs` are noise.

Where to fix: **driver** for MySQL semantics that any code can hit (types, coercion, syntax, DDL helpers).
**Install interception** only for one-off SQL in a single patch or tool: a DI preference for the patch class (patches are
built by the object manager), whose `getAliases()` returns the core class so `patch_list` records it. Not a plugin: the
`Interceptor` class name would be recorded. A Harbuz `db_schema.xml` can redefine core columns, and
`Setup/Recurring*.php` runs after every install/upgrade. Setup-app classes (`Installer`, `ConnectionFactory`) are
swapped in `setup/config/autoload/harbuz.global.php`.

## Fixed

2026-10-23, verified through the adapter against PostgreSQL (`var/harbuz-probe/values.php`: results compared with
MySQL semantics; DML and DDL on temporary tables or rolled back).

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
| Strict `GROUP BY`: ungrouped columns next to an aggregate in one expression (`COALESCE(CASE WHEN cisi.qty > 0 ... ELSE MAX(cisi.is_in_stock) END)`, bundle `CASE WHEN group_type = 0 THEN MIN(price) ...`) | stock indexer `DefaultStock`, bundle price indexer | `Sql\UngroupedReferenceWrapper`, called by `fixUngroupedColumns()`: column references outside aggregates are wrapped in `MIN()`; unqualified names only when they are columns of an inspected FROM table. Constants (`NULL AS price`) are no longer wrapped: `MIN(NULL)` is text |
| Strict `GROUP BY` in selects rendered as text (`"EXISTS (" . $select->assemble() . ")"`, `insertFromSelect()`) | catalog search bundle option availability (`BundleChildStockStatusModifier`), every indexer `INSERT ... SELECT` | the select fixups moved from `_prepareQuery()` to `Harbuz\Db\Select::assemble()` (`Pgsql::prepareSelect()`), so every rendering gets them |
| `GROUP BY alias` where the alias is not a column of the FROM tables | category products indexer (`GROUP BY visibility`) | the aliased column is grouped and left as is; when the name is also a FROM column (`e.entity_id AS parent_id ... GROUP BY parent_id`), both databases group by the column, so the aliased one is aggregated |
| Condition selected as a column, compared with a number (`(MAX(a) = 1 AND ...) AS is_available ... WHERE is_available = 1`) | catalog search bundle option availability | `castConditionColumns()`: `CAST((...) AS INTEGER)`, as MySQL returns 1 / 0; `FunctionMapper::isCondition()` looks through enclosing parentheses |
| `ROUND(double precision, int)` | price indexer | `FunctionMapper`, `ROUND((x)::numeric, d)` |
| EAV value `UNION` cast to text although all branches are int | product EAV indexer (`Indexer\Eav\Source`, inserted into an integer column) | `UnionValueCaster` casts only when the branches read value tables of different types |
| `CREATE TABLE ... LIKE` loses the table comment (`setup:db:status` reports catalogrule tables changed after each catalog rule reindex) | catalog rule `IndexerTableSwapper` | the comment is copied in the generated `DO` block |
| Setup application connects through the MySQL adapter (`SQLSTATE[HY000] [2002] Connection refused`) | `Setup\Module\ConnectionFactory`, `Setup\Validator\DbValidator` | `setup/config/autoload/harbuz.global.php`. Magento 2.4.9 replaced laminas-mvc by `Framework\Setup\Mvc\MvcApplication`, which no longer applies `service_manager` from autoload files; the classes are now swapped by Laminas Di type aliases (`dependencies.auto.types`), which still read the merged config. Fixed 2026-11-08, verified with `setup:upgrade` on `db_pgtest` |

| `CREATE [OR REPLACE] [ALGORITHM=] [DEFINER=] SQL SECURITY INVOKER VIEW` | MSI `CreateLegacyStockStatusView` (fresh install), MSI stock views | `SyntaxMapper`, clauses dropped |
| INSERT leaving out a NOT NULL column without default (`indexer_state.hash_config`); Magento connects with `SQL_MODE=''`, so MySQL stores `''`/0 | `Indexer` recurring (fresh install), any adapter insert | `executeInsert()` adds the implicit values (`getImplicitValues()`); raw `INSERT` text and `INSERT ... SELECT` are not covered |
| Core `DB\SelectFactory` builds `Magento\Framework\DB\Select`, which only accepts the MySQL adapter | `FieldDataConverter` (`ConvertSerializedData` patches) | DI preference → `Harbuz\Db\SelectFactory` |
| `__destruct()` with an open transaction: `trigger_error(E_USER_ERROR)` is a fatal deprecation since PHP 8.4 | any failed setup step | roll back and log, as core 2.4.9 |
| `SET value = value*24` on a text column | customer `AddSecurityTrackingAttributes` | `update()`: `<same column> <op> <number>` on a string column gets `CAST(COALESCE(NULLIF(col,''),'0') AS numeric)` |
| `"..."` string literals (`resource_id = "Magento_Cms::media_gallery"`, `CONCAT_WS(" ", ...)`) | `MediaGalleryUi AddMediaGalleryPermissions`, grouped import `Links` | `SyntaxMapper::mapDoubleQuotedLiterals()`, first step of `_prepareQuery()`: a `"..."` that is empty or has a character outside `[A-Za-z0-9_$]` becomes `'...'` |
| `CREATE TEMPORARY TABLE t (INDEX i USING HASH(...)) ENGINE=... IGNORE (SELECT ...)` | `framework/DB/TemporaryTableService` (URL rewrite maps: category/product save, sample data) | preference `Harbuz\Db\TemporaryTableService`: empty table from the select, PK and btree indexes (names prefixed with the table: index names are unique per schema), `INSERT ... ON CONFLICT DO NOTHING` = `IGNORE` |
| `sku IN (?)` with lowercased SKUs; MySQL `_ci` collations match, PostgreSQL did not | `CatalogImportExport Import/Product::saveProductEntity()` (every CSV product import; ConfigurableSampleData: only 146 of 2040 products complete) | `citext` on the case-insensitive columns, see *Case-insensitive columns* |
| Fraction written to an integer column (`rating_option_vote_aggregated.percent = '66.666666666667'`); MySQL rounds | review aggregation (ReviewSampleData), any adapter insert/update | `executeInsert()`/`update()` round fractional strings and floats for integer columns (half away from zero) |

2026-12-22: a fresh `setup:install` on PG completes with these fixes, with and without sample data (1559/1559). With
`citext` the sample data matches the MySQL-installed dev DB (2040 products).

2026-11-08: the rows above from "Strict `GROUP BY`" to `CREATE TABLE ... LIKE` were verified on `db_pgtest` (Magento 2.4.9): `setup:upgrade` completes, a full `indexer:reindex` rebuilds all 14 indexers, and `setup:db:status` is up to date afterwards (`var/harbuz-probe/reindex-clone.sh`).

## Not verified

- Raw SQL in `.phtml`, DB-stored SQL and third-party modules.
- MySQL-only constructs built through `Select` parts in ways the regex scan doesn't see (e.g. string `columns()`
  expressions assembled from variables); these surface in P0.2 integration runs.
- Setup code that relies on DDL implicit commits.
