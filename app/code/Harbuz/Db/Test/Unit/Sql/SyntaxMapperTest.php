<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Test\Unit\Sql;

use Harbuz\Db\Sql\SyntaxMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SyntaxMapperTest extends TestCase
{
    public static function mapProvider(): array
    {
        return [
            'mixed-case alias in join' => [
                'SELECT "eA".* FROM "t" AS "main" LEFT JOIN "u" AS "eA" ON main.id = eA.user_id WHERE (eA.b = 1)',
                'SELECT "eA".* FROM "t" AS "main" LEFT JOIN "u" AS "eA" ON main.id = "eA".user_id WHERE ("eA".b = 1)',
            ],
            'mixed-case alias in literal' => [
                'SELECT 1 FROM "u" AS "eA" WHERE "eA".b = \'eA.c\' AND xeA.d = 1 AND s.eA.e = 2',
                'SELECT 1 FROM "u" AS "eA" WHERE "eA".b = \'eA.c\' AND xeA.d = 1 AND s.eA.e = 2',
            ],
            'lower case alias' => [
                'SELECT 1 FROM "u" AS "ea" WHERE eA.b = 1',
                'SELECT 1 FROM "u" AS "ea" WHERE eA.b = 1',
            ],
            'unquoted mixed-case alias' => [
                'SELECT 1 FROM u AS eA WHERE eA.b = 1',
                'SELECT 1 FROM u AS eA WHERE eA.b = 1',
            ],
            'regexp' => [
                "SELECT * FROM t WHERE sku REGEXP '^a'",
                "SELECT * FROM t WHERE sku ~* '^a'",
            ],
            'not rlike' => [
                "SELECT * FROM t WHERE sku NOT RLIKE '^a'",
                "SELECT * FROM t WHERE sku !~* '^a'",
            ],
            'regexp in literal' => [
                "SELECT 'a REGEXP b' FROM t",
                "SELECT 'a REGEXP b' FROM t",
            ],
            'largest number' => [
                'SELECT LEAST(price, COALESCE(t.price, ~0), CASE WHEN a THEN b ELSE ~0 END) FROM t WHERE a = ~ 0',
                'SELECT LEAST(price, COALESCE(t.price, 18446744073709551615), '
                    . 'CASE WHEN a THEN b ELSE 18446744073709551615 END) FROM t WHERE a = 18446744073709551615',
            ],
            'not the largest number' => [
                "SELECT ~1, ~01, ~0.5, '~0' FROM t WHERE a !~0 AND b ~~0",
                "SELECT ~1, ~01, ~0.5, '~0' FROM t WHERE a !~0 AND b ~~0",
            ],
            'index hint' => [
                'SELECT * FROM t FORCE INDEX (idx_a) WHERE a = 1',
                'SELECT * FROM t WHERE a = 1',
            ],
            'index hint for order by' => [
                'SELECT * FROM t USE KEY FOR ORDER BY (idx_a, idx_b) ORDER BY a',
                'SELECT * FROM t ORDER BY a',
            ],
            'optimize table' => [
                'OPTIMIZE TABLE "catalog_product_entity", sales_order;',
                'ANALYZE "catalog_product_entity", sales_order',
            ],
            'analyze local table' => [
                'ANALYZE LOCAL TABLE t',
                'ANALYZE t',
            ],
            'delete limit' => [
                'DELETE FROM t WHERE a = 1 ORDER BY id LIMIT 100',
                'DELETE FROM t WHERE ctid IN (SELECT ctid FROM t WHERE a = 1 ORDER BY id LIMIT 100)',
            ],
            'update limit with alias' => [
                'UPDATE t AS x SET a = 2 WHERE b IN (1, 2) LIMIT ?',
                'UPDATE t AS x SET a = 2 WHERE x.ctid IN (SELECT x.ctid FROM t AS x WHERE b IN (1, 2) LIMIT ?)',
            ],
            'limit in subquery only' => [
                'DELETE FROM t WHERE id IN (SELECT id FROM s LIMIT 5)',
                'DELETE FROM t WHERE id IN (SELECT id FROM s LIMIT 5)',
            ],
            'view sql security' => [
                "CREATE\n SQL SECURITY INVOKER\n VIEW v AS SELECT a FROM t;",
                "CREATE\n VIEW v AS SELECT a FROM t;",
            ],
            'view all options' => [
                'CREATE OR REPLACE ALGORITHM = MERGE DEFINER = `root`@`%` SQL SECURITY DEFINER VIEW v AS SELECT 1',
                'CREATE OR REPLACE VIEW v AS SELECT 1',
            ],
            'plain view' => [
                'CREATE VIEW v AS SELECT 1',
                'CREATE VIEW v AS SELECT 1',
            ],
            'plain select' => [
                'SELECT * FROM t LIMIT 10',
                'SELECT * FROM t LIMIT 10',
            ],
        ];
    }

    #[DataProvider('mapProvider')]
    public function testMap(string $sql, string $expected): void
    {
        $this->assertSame($expected, (new SyntaxMapper())->map($sql));
    }

    public static function doubleQuotedProvider(): array
    {
        return [
            'acl resource' => [
                'SELECT "rule_id" FROM "authorization_rule" WHERE (resource_id = "Magento_Cms::media_gallery")',
                'SELECT "rule_id" FROM "authorization_rule" WHERE (resource_id = \'Magento_Cms::media_gallery\')',
            ],
            'space and quotes' => [
                'SELECT CONCAT_WS(" ", a, b), "it\'s" FROM t',
                'SELECT CONCAT_WS(\' \', a, b), \'it\'\'s\' FROM t',
            ],
            'empty' => ['SELECT * FROM t WHERE a = ""', "SELECT * FROM t WHERE a = ''"],
            'qualified identifiers' => ['SELECT "e"."entity_id" FROM "t" AS "e"', 'SELECT "e"."entity_id" FROM "t" AS "e"'],
            'inside literal' => ["SELECT 'say \"a b\"' FROM t", "SELECT 'say \"a b\"' FROM t"],
            'word stays identifier' => ['SELECT * FROM t WHERE media_type="image"', 'SELECT * FROM t WHERE media_type="image"'],
        ];
    }

    #[DataProvider('doubleQuotedProvider')]
    public function testMapDoubleQuotedLiterals(string $sql, string $expected): void
    {
        $this->assertSame($expected, (new SyntaxMapper())->mapDoubleQuotedLiterals($sql));
    }
}
