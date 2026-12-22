<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Test\Unit\Sql;

use Harbuz\Db\Sql\ConditionMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConditionMapperTest extends TestCase
{
    /**
     * [[x]] stands for the rewritten operand x
     */
    public static function mapProvider(): array
    {
        return [
            'where' => ['SELECT "a"."b" FROM "a" WHERE ([[entity_id]])'],
            'where without parentheses' => ['SELECT 1 FROM a WHERE [["a"."b"]] ORDER BY c'],
            'number' => ['SELECT 1 FROM a WHERE [[1]]'],
            'and in case' => [
                'SELECT MAX(COALESCE(CASE WHEN [[options.required]] AND options.stock_status = 0 THEN 1 ELSE 0 END)) FROM o',
            ],
            'last operand' => ['SELECT 1 FROM a WHERE (b = 1) AND ([[c]]) OR (d = 2 OR NOT [[e]]) GROUP BY f'],
            'all operands' => ['SELECT 1 FROM a WHERE ([[b]] AND [[c]] AND [[d]])'],
            'join' => ['SELECT 1 FROM a LEFT JOIN b ON a.id = b.id AND [[b.active]] LEFT JOIN c ON [[c.x]] WHERE d = 1'],
            'names that end in a keyword' => [
                'SELECT 1 FROM a JOIN b ON sales_order.id = b.id AND ccas.id = 1 WHERE (border = 1) AND [[x_and]] OR land.c = 2',
            ],
            'having' => ['SELECT a FROM b GROUP BY a HAVING [[a]] LIMIT 5'],
            'update' => ['UPDATE a SET b = 1 WHERE [[c]]'],
            'after between' => ['SELECT 1 FROM a WHERE b BETWEEN 1 AND 2 AND [[c]]'],
            'between' => ['SELECT 1 FROM a WHERE b BETWEEN c AND d AND e BETWEEN 1 AND (5)'],
            'comparisons' => ['SELECT 1 FROM a WHERE (b) = 1 AND c IN (d) AND e IS NOT NULL AND f(g) = 1 OR h LIKE i'],
            'boolean keywords' => ['SELECT 1 FROM a WHERE TRUE AND NOT false OR NULL'],
            'literals' => ["SELECT 1 FROM a WHERE b = 'x AND c' AND 'd' OR \"e\" = 'WHERE f'"],
            'comment' => ['SELECT 1 FROM a WHERE /* b AND */ c = 1'],
            'simple case' => ['SELECT CASE a WHEN b THEN c ELSE d END FROM e'],
            'arguments' => ['SELECT DISTINCT ON (a) b, COALESCE(c, d), f(e) FROM g'],
            'exists' => ['SELECT 1 FROM a WHERE NOT EXISTS (SELECT b FROM c)'],
            'conflict' => ['INSERT INTO a (b) VALUES (1) ON CONFLICT (b) DO UPDATE SET c = 1'],
            'ddl' => ['CREATE INDEX a ON b'],
        ];
    }

    #[DataProvider('mapProvider')]
    public function testMap(string $template): void
    {
        $sql = str_replace(['[[', ']]'], '', $template);
        $expected = preg_replace('/\[\[(.*?)\]\]/', "(($1)::text ~ '^( *[-+]*[0-9.]*[1-9]|true\$)')", $template);
        $mapper = new ConditionMapper();
        $this->assertSame($expected, $mapper->map($sql));
        $this->assertSame($expected, $mapper->map($expected), 'A second run changes nothing');
    }
}
