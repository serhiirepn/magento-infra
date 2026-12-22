<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\TestFramework\Db\Adapter;

use Magento\TestFramework\Db\Adapter\TransactionInterface;

/**
 * PostgreSQL adapter with the transparent transactions of the integration test framework (DB isolation)
 *
 * Counterpart of \Magento\TestFramework\Db\Adapter\Mysql; replaces \Harbuz\Db\Adapter\Pdo\Pgsql in the
 * integration tests through a test framework preference (dev/tests/integration/etc/di/preferences/harbuz.php).
 */
class Pgsql extends \Harbuz\Db\Adapter\Pdo\Pgsql implements TransactionInterface
{
    /**
     * @var int
     */
    protected $_levelAdjustment = 0;

    /**
     * @inheritdoc
     */
    public function beginTransparentTransaction()
    {
        $this->_levelAdjustment += 1;
        return $this->beginTransaction();
    }

    /**
     * @inheritdoc
     */
    public function commitTransparentTransaction()
    {
        $this->_levelAdjustment -= 1;
        return $this->commit();
    }

    /**
     * @inheritdoc
     */
    public function rollbackTransparentTransaction()
    {
        $this->_levelAdjustment -= 1;
        return $this->rollBack();
    }
}
