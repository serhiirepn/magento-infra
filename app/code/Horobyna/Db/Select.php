<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Horobyna\Db;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select\SelectRenderer;
use Horobyna\Db\Adapter\Pdo\Pgsql;

/**
 * Select that accepts any Zend-based database adapter
 *
 * \Magento\Framework\DB\Select type-hints its adapter as \Magento\Framework\DB\Adapter\Pdo\Mysql, which would force
 * the PostgreSQL adapter to extend the MySQL one. This subclass only relaxes the constructor: PHP does not check
 * constructor signatures against the parent, so instances still satisfy every \Magento\Framework\DB\Select type-hint.
 * It also renders SQL that PostgreSQL accepts, see assemble().
 */
class Select extends \Magento\Framework\DB\Select
{
    /**
     * Whether assemble() is applying the adapter's fixups, which assemble clones of this select
     *
     * @var bool
     */
    private $isPreparing = false;

    /**
     * @param AdapterInterface&\Zend_Db_Adapter_Abstract $adapter
     * @param SelectRenderer $selectRenderer
     * @param array $parts
     */
    public function __construct(
        AdapterInterface&\Zend_Db_Adapter_Abstract $adapter,
        SelectRenderer $selectRenderer,
        $parts = []
    ) {
        // Same as the parent constructor, which cannot be called with a non-MySQL adapter
        self::$_partsInit = array_merge(self::$_partsInit, $parts);
        if (!isset(self::$_partsInit[self::STRAIGHT_JOIN])) {
            self::$_partsInit = [self::STRAIGHT_JOIN => false] + self::$_partsInit;
        }

        // The renderer property is private to the parent, which uses it in assemble() and __wakeup()
        \Closure::bind(
            function (SelectRenderer $selectRenderer) {
                $this->selectRenderer = $selectRenderer;
            },
            $this,
            \Magento\Framework\DB\Select::class
        )($selectRenderer);

        \Zend_Db_Select::__construct($adapter);
    }

    /**
     * Render the select as SQL that PostgreSQL accepts where MySQL is more lenient (see Pgsql::prepareSelect())
     *
     * The fixups are applied here rather than when a query runs, because selects are also rendered into the SQL of
     * other queries, e.g. "EXISTS (" . $select->assemble() . ")" or INSERT ... SELECT.
     *
     * @return string|null
     */
    public function assemble()
    {
        $adapter = $this->getAdapter();
        if ($this->isPreparing || !$adapter instanceof Pgsql) {
            return parent::assemble();
        }
        $this->isPreparing = true;
        try {
            $prepared = $adapter->prepareSelect($this);
            if ($prepared === $this) {
                return parent::assemble();
            }
            return $prepared instanceof \Magento\Framework\DB\Select ? $prepared->assemble() : $prepared;
        } finally {
            $this->isPreparing = false;
        }
    }
}
