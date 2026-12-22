<?php
/**
 * PostgreSQL database adapter for Magento
 */
declare(strict_types=1);

namespace Harbuz\Db\Lock;

use Harbuz\Db\Lock\Backend\Database;
use Magento\Framework\App\ResourceConnection;
use Magento\InventorySales\Model\ResourceModel\AcquireInventoryLock;

/**
 * Inventory lock of a SKU and stock while an order is placed, with PostgreSQL advisory locks
 *
 * The core class calls GET_LOCK() and RELEASE_LOCK() itself instead of using the lock manager. This one always uses
 * the database lock, whatever "lock/provider" is configured, as core does.
 */
class InventoryLock extends AcquireInventoryLock
{
    /**
     * Seconds to wait for the lock, as in the core class
     */
    private const TIMEOUT = 10;

    /**
     * @var Database
     */
    private $lock;

    /**
     * Names of the locks held, as keys
     *
     * @var array
     */
    private $heldLocks = [];

    /**
     * @param ResourceConnection $resourceConnection
     * @param Database $lock
     */
    public function __construct(ResourceConnection $resourceConnection, Database $lock)
    {
        parent::__construct($resourceConnection);
        $this->lock = $lock;
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        parent::_resetState();
        $this->heldLocks = [];
    }

    /**
     * @inheritdoc
     */
    public function execute(string $sku, int $stockId): bool
    {
        $name = $this->getName($sku, $stockId);
        if (!$this->lock->lock($name, self::TIMEOUT)) {
            return false;
        }
        $this->heldLocks[$name] = true;
        return true;
    }

    /**
     * @inheritdoc
     */
    public function release(string $sku, int $stockId): bool
    {
        $name = $this->getName($sku, $stockId);
        unset($this->heldLocks[$name]);
        return $this->lock->unlock($name);
    }

    /**
     * @inheritdoc
     */
    public function releaseAll(): void
    {
        try {
            foreach (array_keys($this->heldLocks) as $name) {
                $this->lock->unlock($name);
            }
        } catch (\Throwable $e) { //phpcs:ignore Magento2.CodeAnalysis.EmptyBlock.DetectedCatch
            // PostgreSQL releases the locks when the connection closes
        } finally {
            $this->heldLocks = [];
        }
    }

    /**
     * Get the lock name of a SKU and stock, the same as in the core class
     *
     * @param string $sku
     * @param int $stockId
     * @return string
     */
    private function getName(string $sku, int $stockId): string
    {
        // phpcs:ignore Magento2.Security.InsecureFunction
        return sprintf('inv_lock_%d_%s', $stockId, md5($sku));
    }
}
