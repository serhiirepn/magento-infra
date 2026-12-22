<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;

/**
 * Creates temporary tables from selects with PostgreSQL DDL
 *
 * The core service runs "CREATE TEMPORARY TABLE t (INDEX i USING HASH(...)) ENGINE=... IGNORE (SELECT ...)"
 * (URL rewrite maps on category/product save). Here the table is created empty with the select's columns, gets the
 * primary key and indexes, and is filled with INSERT ... ON CONFLICT DO NOTHING, which keeps the first row for every
 * unique key like MySQL's IGNORE. Index names get the table name as prefix, since PostgreSQL index names are unique per
 * schema and callers reuse them for every table; indexes are btree because hash indexes have one column only.
 */
class TemporaryTableService extends \Magento\Framework\DB\TemporaryTableService
{
    /**
     * PostgreSQL identifier length limit
     */
    private const MAX_NAME_LENGTH = 63;

    /**
     * @var array
     */
    private $allowedIndexMethods;

    /**
     * @var array
     */
    private $allowedEngines;

    /**
     * @var \Magento\Framework\Math\Random
     */
    private $random;

    /**
     * @var AdapterInterface[]
     */
    private $createdTableAdapters = [];

    /**
     * @param \Magento\Framework\Math\Random $random
     * @param array $allowedIndexMethods
     * @param array $allowedEngines
     */
    public function __construct(
        \Magento\Framework\Math\Random $random,
        $allowedIndexMethods = [],
        $allowedEngines = []
    ) {
        parent::__construct($random, $allowedIndexMethods, $allowedEngines);
        $this->random = $random;
        $this->allowedIndexMethods = $allowedIndexMethods;
        $this->allowedEngines = $allowedEngines;
    }

    /**
     * @inheritdoc
     */
    public function createFromSelect(
        Select $select,
        AdapterInterface $adapter,
        array $indexes = [],
        $indexMethod = self::INDEX_METHOD_HASH,
        $dbEngine = self::DB_ENGINE_INNODB
    ) {
        if (!in_array($indexMethod, $this->allowedIndexMethods)) {
            throw new \InvalidArgumentException(
                sprintf('indexMethod must be one of %s', implode(',', $this->allowedIndexMethods))
            );
        }
        if (!in_array($dbEngine, $this->allowedEngines)) {
            throw new \InvalidArgumentException(
                sprintf('dbEngine must be one of %s', implode(',', $this->allowedEngines))
            );
        }

        $name = $this->random->getUniqueHash('tmp_select_');
        $table = $adapter->quoteIdentifier($name);
        $bind = $select->getBind();

        $adapter->query(sprintf('CREATE TEMPORARY TABLE %s AS SELECT * FROM (%s) AS s LIMIT 0', $table, $select), $bind);
        foreach ($indexes as $indexName => $columns) {
            $renderedColumns = implode(',', array_map([$adapter, 'quoteIdentifier'], $columns));
            if ($indexName === 'PRIMARY') {
                $adapter->query(sprintf('ALTER TABLE %s ADD PRIMARY KEY (%s)', $table, $renderedColumns));
                continue;
            }
            $adapter->query(sprintf(
                'CREATE %sINDEX %s ON %s (%s)',
                strpos($indexName, 'UNQ_') === 0 ? 'UNIQUE ' : '',
                $adapter->quoteIdentifier(substr($name . '_' . $indexName, 0, self::MAX_NAME_LENGTH)),
                $table,
                $renderedColumns
            ));
        }
        $adapter->query(sprintf('INSERT INTO %s %s ON CONFLICT DO NOTHING', $table, $select), $bind);

        $this->createdTableAdapters[$name] = $adapter;

        return $name;
    }

    /**
     * @inheritdoc
     */
    public function dropTable($name)
    {
        if (!empty($name) && isset($this->createdTableAdapters[$name])) {
            $this->createdTableAdapters[$name]->dropTemporaryTable($name);
            unset($this->createdTableAdapters[$name]);
            return true;
        }
        return false;
    }
}
