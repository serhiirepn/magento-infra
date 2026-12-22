<?php
/**
 * PostgreSQL database adapter for Magento
 */
declare(strict_types=1);

namespace Harbuz\Db\Test\Integration;

use Harbuz\Db\Lock\Backend\Database;
use Harbuz\Db\Lock\InventoryLock;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\InventorySales\Model\ResourceModel\AcquireInventoryLock;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Two connections compete for the inventory lock of a SKU
 */
class InventoryLockTest extends TestCase
{
    private const SKU = 'harbuz-lock-probe';
    private const STOCK_ID = 1;

    /**
     * @var AcquireInventoryLock
     */
    private $first;

    /**
     * @var InventoryLock
     */
    private $second;

    /**
     * @var \Magento\Framework\DB\Adapter\AdapterInterface
     */
    private $secondConnection;

    protected function setUp(): void
    {
        if (!defined('HARBUZ_TESTS_DB') || HARBUZ_TESTS_DB !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL only: MariaDB uses the core class.');
        }
        $objectManager = Bootstrap::getObjectManager();
        $this->first = $objectManager->create(AcquireInventoryLock::class);

        $config = $objectManager->get(DeploymentConfig::class);
        $this->secondConnection = $objectManager->get(ConnectionFactory::class)
            ->create($config->get('db/connection/default'));
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->secondConnection);
        $this->second = new InventoryLock($resource, new Database($resource, $config));
    }

    protected function tearDown(): void
    {
        if ($this->secondConnection !== null) {
            $this->first->releaseAll();
            $this->second->releaseAll();
            $this->secondConnection->closeConnection();
        }
    }

    public function testCoreClassIsReplaced(): void
    {
        $this->assertInstanceOf(InventoryLock::class, $this->first);
        $pid = 'SELECT pg_backend_pid()';
        $this->assertNotEquals(
            Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection()->fetchOne($pid),
            $this->secondConnection->fetchOne($pid)
        );
    }

    /**
     * The second connection waits, gives up, and gets the lock once it is released
     */
    public function testLockIsExclusive(): void
    {
        $this->assertTrue($this->first->execute(self::SKU, self::STOCK_ID));

        $start = microtime(true);
        $this->assertFalse($this->second->execute(self::SKU, self::STOCK_ID));
        $this->assertEqualsWithDelta(10, microtime(true) - $start, 2);

        $this->assertTrue($this->first->release(self::SKU, self::STOCK_ID));
        $this->assertTrue($this->second->execute(self::SKU, self::STOCK_ID));
    }

    /**
     * Other SKUs and stocks are not blocked
     */
    public function testLockIsPerSkuAndStock(): void
    {
        $this->assertTrue($this->first->execute(self::SKU, self::STOCK_ID));
        $this->assertTrue($this->second->execute(self::SKU . '-2', self::STOCK_ID));
        $this->assertTrue($this->second->execute(self::SKU, self::STOCK_ID + 1));
    }

    public function testReleaseAll(): void
    {
        $this->assertTrue($this->first->execute(self::SKU, self::STOCK_ID));
        $this->assertTrue($this->first->execute(self::SKU . '-2', self::STOCK_ID));
        $this->first->releaseAll();
        $this->assertTrue($this->second->execute(self::SKU, self::STOCK_ID));
        $this->assertTrue($this->second->execute(self::SKU . '-2', self::STOCK_ID));
    }

    /**
     * A lost connection does not leave the lock behind
     */
    public function testLockEndsWithConnection(): void
    {
        $this->assertTrue($this->second->execute(self::SKU, self::STOCK_ID));
        $this->secondConnection->closeConnection();
        $this->assertTrue($this->first->execute(self::SKU, self::STOCK_ID));
    }
}
