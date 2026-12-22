<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Test\Unit\Sql;

use Harbuz\Db\Sql\DivisionMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DivisionMapperTest extends TestCase
{
    public static function mapProvider(): array
    {
        return [
            'subquery' => [
                'SELECT COUNT(*) / (SELECT COUNT(*) FROM "t") as count FROM "t" WHERE (id IN (1, 2))',
                'SELECT COUNT(*) / NULLIF(((SELECT COUNT(*) FROM "t"))::numeric, 0) as count FROM "t" WHERE (id IN (1, 2))',
            ],
            'call' => [
                'SELECT SUM(a)/SUM(t.b) FROM t',
                'SELECT SUM(a)/NULLIF((SUM(t.b))::numeric, 0) FROM t',
            ],
            'column' => [
                'SELECT 1/rate, a / "t"."b", c / t.d::numeric(12, 4) FROM t',
                'SELECT 1/NULLIF((rate)::numeric, 0), a / NULLIF(("t"."b")::numeric, 0), '
                . 'c / NULLIF((t.d::numeric(12, 4))::numeric, 0) FROM t',
            ],
            'placeholder' => [
                'SELECT a / ?, b / :rate FROM t',
                'SELECT a / NULLIF((?)::numeric, 0), b / NULLIF((:rate)::numeric, 0) FROM t',
            ],
            'nested' => [
                'SELECT a / (b / c) / d FROM t',
                'SELECT a / NULLIF(((b / NULLIF((c)::numeric, 0)))::numeric, 0) / NULLIF((d)::numeric, 0) FROM t',
            ],
            'number' => ['SELECT price / 100 FROM t', 'SELECT price / 100 FROM t'],
            'case' => [
                'SELECT a / CASE WHEN b = 1 THEN 1 ELSE 2 END FROM t',
                'SELECT a / CASE WHEN b = 1 THEN 1 ELSE 2 END FROM t',
            ],
            'window' => ['SELECT a / SUM(b) OVER () FROM t', 'SELECT a / SUM(b) OVER () FROM t'],
            'literals and comments' => [
                "SELECT 'a/b', \"c/d\", E'it\\'s/x' /* e/f */ FROM t -- g/h",
                "SELECT 'a/b', \"c/d\", E'it\\'s/x' /* e/f */ FROM t -- g/h",
            ],
            'literal before division' => [
                "SELECT 'it''s/x', a / b FROM t",
                "SELECT 'it''s/x', a / NULLIF((b)::numeric, 0) FROM t",
            ],
        ];
    }

    #[DataProvider('mapProvider')]
    public function testMap(string $sql, string $expected): void
    {
        $this->assertSame($expected, (new DivisionMapper())->map($sql));
    }

    /**
     * Paths in the values of a large INSERT are not scanned character by character
     */
    public function testLargeInsert(): void
    {
        $sql = 'INSERT INTO t (path) VALUES ' . implode(', ', array_fill(0, 100000, "('/a/b/c.jpg')"));
        $start = microtime(true);
        $this->assertSame($sql, (new DivisionMapper())->map($sql));
        $this->assertLessThan(0.5, microtime(true) - $start);
    }
}
