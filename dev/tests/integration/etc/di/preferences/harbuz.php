<?php
/**
 * PostgreSQL database adapter for Magento
 *
 * Integration test framework preferences on PostgreSQL. Primary preferences are overridden by module
 * di.xml files, but no module configures the concrete adapter class, which PgsqlFactory creates through the object
 * manager. Without Harbuz_Db (the MySQL runs) the preference is never used.
 */
return [
    \Harbuz\Db\Adapter\Pdo\Pgsql::class => \Harbuz\TestFramework\Db\Adapter\Pgsql::class,
];
