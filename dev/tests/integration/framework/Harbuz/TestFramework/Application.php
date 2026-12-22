<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\TestFramework;

/**
 * Integration test application on PostgreSQL: cleanup and dumps of the test database go through psql/pg_dump
 *
 * Used by dev/tests/integration/framework/bootstrap-pgsql.php, a copy of the core
 * bootstrap with this class.
 */
class Application extends \Magento\TestFramework\Application
{
    /**
     * @inheritdoc
     */
    public function getDbInstance()
    {
        if (!$this->_db instanceof Db\Pgsql) {
            // The parent reads the connection from the sandbox env.php or the install config
            $db = parent::getDbInstance();
            $this->_db = new Db\Pgsql(
                $db->getHost(),
                $db->getUser(),
                $db->getPassword(),
                $db->getSchema(),
                $this->getTempDir(),
                $this->_shell
            );
        }
        return $this->_db;
    }
}
