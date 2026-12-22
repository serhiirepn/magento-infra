<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Setup\Declaration\Schema;

/**
 * Varchar columns that are stored as citext, so that they compare like MySQL _ci collations
 *
 * Core relies on case-insensitive SKUs, emails, codes and URL paths (e.g. the product import looks SKUs up
 * lowercased). The list is configured in di.xml: "table.column", or "*.column" for a column of every table.
 * See docs/driver-gaps.md, "Open: case-insensitive columns".
 */
class CaseInsensitiveColumns
{
    /**
     * @var array<string, true>
     */
    private $columns;

    /**
     * @param string[] $columns
     */
    public function __construct(array $columns = [])
    {
        $this->columns = array_fill_keys(array_values($columns), true);
    }

    /**
     * Check whether a column of a table (name without prefix) is case-insensitive
     *
     * @param string $tableName
     * @param string $columnName
     * @return bool
     */
    public function isCaseInsensitive(string $tableName, string $columnName): bool
    {
        return isset($this->columns[$tableName . '.' . $columnName]) || isset($this->columns['*.' . $columnName]);
    }
}
