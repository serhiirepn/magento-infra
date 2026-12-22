<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Test\Unit\Sql;

use Harbuz\Db\Sql\FunctionMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FunctionMapperTest extends TestCase
{
    /**
     * @var FunctionMapper
     */
    private $mapper;

    protected function setUp(): void
    {
        $this->mapper = new FunctionMapper();
    }

    public static function mapProvider(): array
    {
        return [
            'least with values that can be null' => [
                "SELECT LEAST(a, IFNULL(b, 5), 'x', IFNULL(c, d)) FROM t",
                "SELECT (CASE WHEN (a) IS NULL OR (COALESCE(c, d)) IS NULL THEN NULL"
                    . " ELSE LEAST(a, COALESCE(b, 5), 'x', COALESCE(c, d)) END) FROM t",
            ],
            'greatest without null' => [
                'SELECT GREATEST(IFNULL(a, 0), 1) FROM t',
                'SELECT GREATEST(COALESCE(a, 0), 1) FROM t',
            ],
            'least with placeholder' => [
                'SELECT LEAST(a + ?, 1) FROM t',
                'SELECT LEAST(a + ?, 1) FROM t',
            ],
            'if with a number and a condition' => [
                'SELECT IF(a = 1, 0, MAX(b) = 0 AND c = 1), IF(a = 1, b = 1, c = 1), IF(a = 1, b = 1, NULL) FROM t',
                'SELECT (CASE WHEN a = 1 THEN 0 ELSE (MAX(b) = 0 AND c = 1)::integer END),'
                    . ' (CASE WHEN a = 1 THEN b = 1 ELSE c = 1 END), (CASE WHEN a = 1 THEN b = 1 ELSE NULL END) FROM t',
            ],
            'if with case and subquery' => [
                'SELECT IF(a = 1, 0, CASE WHEN b = 1 THEN 2 END), IF(a = 1, 0, (SELECT c FROM d WHERE e = 1)) FROM t',
                'SELECT (CASE WHEN a = 1 THEN 0 ELSE CASE WHEN b = 1 THEN 2 END END),'
                    . ' (CASE WHEN a = 1 THEN 0 ELSE (SELECT c FROM d WHERE e = 1) END) FROM t',
            ],
            'sum as operand of and' => [
                'SELECT (CASE WHEN (MIN(a) >= 0 AND SUM(b)) OR c = 1 THEN 1 ELSE 0 END) FROM t',
                'SELECT (CASE WHEN (MIN(a) >= 0 AND (SUM(b) <> 0)) OR c = 1 THEN 1 ELSE 0 END) FROM t',
            ],
            'sum as first operand' => [
                'SELECT 1 FROM t HAVING (SUM(a) OR MAX(b) > 1)',
                'SELECT 1 FROM t HAVING ((SUM(a) <> 0) OR MAX(b) > 1)',
            ],
            'sum in parentheses in having' => [
                'SELECT 1 FROM t GROUP BY c HAVING (SUM(a))',
                'SELECT 1 FROM t GROUP BY c HAVING ((SUM(a) <> 0))',
            ],
            'sum of a condition as operand' => [
                'SELECT 1 FROM t HAVING c = 1 AND MAX(a > 1)',
                'SELECT 1 FROM t HAVING c = 1 AND (MAX(CAST((a > 1) AS INTEGER)) <> 0)',
            ],
            'sum in case when' => [
                'SELECT CASE WHEN SUM(a) THEN 1 ELSE 0 END FROM t',
                'SELECT CASE WHEN (SUM(a) <> 0) THEN 1 ELSE 0 END FROM t',
            ],
            'compared sum' => [
                'SELECT 1 FROM t HAVING a = 1 AND SUM(b) > 0 AND (SUM(c)) < 3 AND SUM(d) + 1 > 2',
                'SELECT 1 FROM t HAVING a = 1 AND SUM(b) > 0 AND (SUM(c)) < 3 AND SUM(d) + 1 > 2',
            ],
            'sum as argument' => [
                'SELECT COALESCE(SUM(a), 0), (SUM(b)), ROUND(SUM(c)) FROM t',
                'SELECT COALESCE(SUM(a), 0), (SUM(b)), ROUND(SUM(c)) FROM t',
            ],
            'sum as bound of between' => [
                'SELECT 1 FROM t HAVING a = 1 AND MAX(b) BETWEEN SUM(c) AND SUM(d)',
                'SELECT 1 FROM t HAVING a = 1 AND MAX(b) BETWEEN SUM(c) AND SUM(d)',
            ],
            'sum after between' => [
                'SELECT 1 FROM t HAVING a BETWEEN 1 AND 2 AND SUM(d)',
                'SELECT 1 FROM t HAVING a BETWEEN 1 AND 2 AND (SUM(d) <> 0)',
            ],
            'ifnull' => [
                "SELECT IFNULL(a, 'x') FROM t",
                "SELECT COALESCE(a, 'x') FROM t",
            ],
            'round to decimal places' => [
                'SELECT ROUND(p.value * (1 - ROUND(t.percentage) / 100), 4) FROM t',
                'SELECT ROUND((p.value * (1 - ROUND(t.percentage) / 100))::numeric, 4) FROM t',
            ],
            'nested ifnull' => [
                'SELECT IFNULL(IFNULL(a, b), c) FROM t',
                'SELECT COALESCE(COALESCE(a, b), c) FROM t',
            ],
            'if' => [
                "SELECT IF(a > 1, 'y', 'n') FROM t",
                "SELECT (CASE WHEN a > 1 THEN 'y' ELSE 'n' END) FROM t",
            ],
            'find_in_set as condition' => [
                'SELECT * FROM t WHERE FIND_IN_SET(2, ids)',
                'SELECT * FROM t WHERE (COALESCE(array_position(string_to_array(CAST(ids AS TEXT), \',\'),'
                    . ' CAST(2 AS TEXT)), 0) > 0)',
            ],
            'group_concat' => [
                "SELECT GROUP_CONCAT(DISTINCT name ORDER BY name SEPARATOR ', ') FROM t",
                "SELECT STRING_AGG(DISTINCT CAST(name AS TEXT), ', ' ORDER BY CAST(name AS TEXT)) FROM t",
            ],
            'field' => [
                'SELECT FIELD(id, 3, 1, 2) FROM t',
                'SELECT COALESCE(array_position(ARRAY[CAST(3 AS TEXT), CAST(1 AS TEXT), CAST(2 AS TEXT)],'
                    . ' CAST(id AS TEXT)), 0) FROM t',
            ],
            'date_format' => [
                "SELECT DATE_FORMAT(created_at, '%Y-%m-%d') FROM t",
                'SELECT TO_CHAR(CAST(created_at AS TIMESTAMP), \'YYYY"-"MM"-"DD\') FROM t',
            ],
            'date_add' => [
                'SELECT DATE_ADD(created_at, INTERVAL 1 DAY) FROM t',
                "SELECT (CAST(created_at AS TIMESTAMP) + (1) * INTERVAL '1 day') FROM t",
            ],
            'bare interval' => [
                'SELECT * FROM t WHERE updated_at < NOW() - INTERVAL 7 DAY',
                "SELECT * FROM t WHERE updated_at < NOW() - (7 * INTERVAL '1 day')",
            ],
            'sql value function' => [
                'SELECT CURRENT_TIMESTAMP() FROM t',
                'SELECT CURRENT_TIMESTAMP FROM t',
            ],
            'cast as signed' => [
                'SELECT CAST(x AS SIGNED) FROM t',
                "SELECT CAST(COALESCE(SUBSTRING(CAST(x AS TEXT) FROM '^[[:space:]]*([-+]{0,1}[0-9]{1,18})'), '0')"
                    . ' AS BIGINT) FROM t',
            ],
            'call in literal' => [
                "SELECT 'IFNULL(a, b)' FROM t",
                "SELECT 'IFNULL(a, b)' FROM t",
            ],
            'wrong argument count' => [
                'SELECT IFNULL(a) FROM t',
                'SELECT IFNULL(a) FROM t',
            ],
            'postgres cast' => [
                'SELECT CAST(x AS INTEGER) FROM t',
                'SELECT CAST(x AS INTEGER) FROM t',
            ],
        ];
    }

    #[DataProvider('mapProvider')]
    public function testMap(string $sql, string $expected): void
    {
        $this->assertSame($expected, $this->mapper->map($sql));
    }

    public static function isConditionProvider(): array
    {
        return [
            'comparison' => ['a != 2', true],
            'function of a condition' => ['f(a != 2)', false],
            'parenthesized condition' => ["(\n MAX(a) = 1 AND\n MIN(b) = 0\n )", true],
            'doubly parenthesized condition' => ['((a = 1))', true],
            'parenthesized value' => ['(a + 1)', false],
            'two groups' => ['(a) + (b = 1)', false],
            'parenthesis in literal' => ["('(a = 1)')", false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('isConditionProvider')]
    public function testIsCondition(string $expression, bool $expected): void
    {
        $this->assertSame($expected, $this->mapper->isCondition($expression));
    }

    public function testTranslateDateFormat(): void
    {
        $this->assertSame(
            'YYYY"-"MM"-"DD" "HH24":"MI":"SS',
            $this->mapper->translateDateFormat('%Y-%m-%d %H:%i:%s')
        );
    }
}
