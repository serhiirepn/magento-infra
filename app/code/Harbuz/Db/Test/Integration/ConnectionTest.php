<?php
/**
 * PostgreSQL database adapter for Magento
 */
declare(strict_types=1);

namespace Harbuz\Db\Test\Integration;

use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Db\Adapter\TransactionInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

/**
 * Checks the test harness itself: the adapter of the database under test, and transaction isolation
 */
class ConnectionTest extends TestCase
{
    private const FLAG_CODE = 'harbuz_isolation_probe';

    /**
     * The connection is the adapter of the database under test, with the test framework transaction API
     */
    public function testAdapterMatchesDatabase(): void
    {
        $connection = $this->getConnection();
        $this->assertInstanceOf(TransactionInterface::class, $connection);
        if (defined('HARBUZ_TESTS_DB') && HARBUZ_TESTS_DB === 'pgsql') {
            $this->assertInstanceOf(\Harbuz\Db\Adapter\Pdo\Pgsql::class, $connection);
            $this->assertSame('magento_integration_tests', $connection->fetchOne('SELECT current_database()'));
        } else {
            $this->assertInstanceOf(\Magento\Framework\DB\Adapter\Pdo\Mysql::class, $connection);
            $this->assertSame('magento_integration_tests', $connection->fetchOne('SELECT DATABASE()'));
        }
    }

    /**
     * A row written in an isolated test...
     */
    #[DbIsolation(true)]
    public function testWriteInIsolation(): void
    {
        $connection = $this->getConnection();
        $connection->insert($connection->getTableName('flag'), ['flag_code' => self::FLAG_CODE, 'state' => 0]);
        $this->assertSame(1, $this->countProbeRows());
    }

    /**
     * ...is rolled back afterwards
     */
    #[Depends('testWriteInIsolation')]
    public function testIsolatedWriteRolledBack(): void
    {
        $this->assertSame(0, $this->countProbeRows());
    }

    /**
     * A reconnect keeps the connection settings: an empty string bound to a number still compares as 0
     */
    #[DbIsolation(false)]
    public function testEmptyNumberAfterReconnect(): void
    {
        $connection = $this->getConnection();
        $connection->closeConnection();
        $select = $connection->select()->from($connection->getTableName('eav_entity_type'), 'entity_type_id')
            ->where('entity_type_id = :id');
        $this->assertFalse($connection->fetchOne($select, ['id' => '']));
    }

    private function countProbeRows(): int
    {
        $connection = $this->getConnection();
        return (int)$connection->fetchOne(
            $connection->select()->from($connection->getTableName('flag'), 'COUNT(*)')
                ->where('flag_code = ?', self::FLAG_CODE)
        );
    }

    private function getConnection(): \Magento\Framework\DB\Adapter\AdapterInterface
    {
        return Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
    }
}
