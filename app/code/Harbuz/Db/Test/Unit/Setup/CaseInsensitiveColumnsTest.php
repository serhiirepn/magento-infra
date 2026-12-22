<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Test\Unit\Setup;

use Harbuz\Db\Setup\Declaration\Schema\CaseInsensitiveColumns;
use PHPUnit\Framework\TestCase;

class CaseInsensitiveColumnsTest extends TestCase
{
    public function testTableColumnAndWildcard(): void
    {
        $columns = new CaseInsensitiveColumns(['sku' => '*.sku', 'email' => 'customer_entity.email']);
        $this->assertTrue($columns->isCaseInsensitive('catalog_product_entity', 'sku'));
        $this->assertTrue($columns->isCaseInsensitive('sales_order_item', 'sku'));
        $this->assertTrue($columns->isCaseInsensitive('customer_entity', 'email'));
        $this->assertFalse($columns->isCaseInsensitive('sales_order', 'customer_email'));
        $this->assertFalse($columns->isCaseInsensitive('customer_entity', 'firstname'));
    }
}
