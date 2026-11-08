<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Horobyna\Db\Test\Unit\Sql;

use Horobyna\Db\Sql\UngroupedReferenceWrapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UngroupedReferenceWrapperTest extends TestCase
{
    public static function wrapProvider(): array
    {
        return [
            'stock status next to MAX()' => [
                'COALESCE(CASE WHEN css.stock_status IS NOT NULL THEN css.stock_status ELSE MAX(cisi.is_in_stock) END)',
                'COALESCE(CASE WHEN MIN(css.stock_status) IS NOT NULL THEN MIN(css.stock_status)'
                    . ' ELSE MAX(cisi.is_in_stock) END)',
            ],
            'grouped reference kept' => ['e.entity_id + SUM(i.qty)', 'e.entity_id + SUM(i.qty)'],
            'quoted names' => ['"cisi"."qty" + MAX("x"."y")', 'MIN("cisi"."qty") + MAX("x"."y")'],
            'grouped quoted reference' => ['"e"."entity_id" + 1', '"e"."entity_id" + 1'],
            'nested aggregate argument' => ['MAX(COALESCE(a.b, c.d))', 'MAX(COALESCE(a.b, c.d))'],
            'subquery kept' => ['(SELECT MAX(x.y) FROM x WHERE x.id = a.id)', '(SELECT MAX(x.y) FROM x WHERE x.id = a.id)'],
            'literal kept' => ["CONCAT('a.b', a.c)", "CONCAT('a.b', MIN(a.c))"],
            'function with schema kept' => ['public.f(a.b)', 'public.f(MIN(a.b))'],
            'cast' => ['a.b::numeric + COUNT(*)', 'MIN(a.b)::numeric + COUNT(*)'],
            'name containing an aggregate name' => ['my_max(a.b)', 'my_max(MIN(a.b))'],
            'unqualified name left' => ['qty + MAX(a.b)', 'qty + MAX(a.b)'],
        ];
    }

    public static function wrapUnqualifiedProvider(): array
    {
        return [
            'bundle price option' => [
                'COALESCE(CASE WHEN group_type = 0 THEN MIN(price) ELSE SUM(price) END)',
                'COALESCE(CASE WHEN MIN(group_type) = 0 THEN MIN(price) ELSE SUM(price) END)',
            ],
            'grouped name kept' => ['entity_id + MAX(price)', 'entity_id + MAX(price)'],
            'keyword and cast type are not columns' => ['CAST(group_type AS INTEGER) + MAX(price)', 'CAST(MIN(group_type) AS INTEGER) + MAX(price)'],
            'cast after a name' => ['group_type::numeric + MAX(price)', 'MIN(group_type)::numeric + MAX(price)'],
            'quoted name' => ['"group_type" + MAX(price)', 'MIN("group_type") + MAX(price)'],
            'qualified reference still handled' => ['a.b + group_type + MAX(price)', 'MIN(a.b) + MIN(group_type) + MAX(price)'],
        ];
    }

    #[DataProvider('wrapUnqualifiedProvider')]
    public function testWrapUnqualified(string $expression, string $expected): void
    {
        $isGrouped = fn (?string $correlationName, string $column) => $column === 'entity_id';
        $isColumn = fn (string $name) => in_array($name, ['group_type', 'price', 'entity_id', 'numeric'], true);
        $this->assertSame($expected, (new UngroupedReferenceWrapper())->wrap($expression, $isGrouped, $isColumn));
    }

    #[DataProvider('wrapProvider')]
    public function testWrap(string $expression, string $expected): void
    {
        $isGrouped = fn (string $correlationName, string $column) => $correlationName === 'e'
            && $column === 'entity_id';
        $this->assertSame($expected, (new UngroupedReferenceWrapper())->wrap($expression, $isGrouped));
    }
}
