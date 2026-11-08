<?php
/**
 * PostgreSQL database adapter for Magento
 *
 * The setup application (setup:install, setup:upgrade...) is built by its own service manager, which module
 * di.xml files do not configure. This replaces its MySQL-only connection factory and database validator.
 *
 * Since Magento 2.4.9 (Magento\Framework\Setup\Mvc\MvcApplication) the service_manager part of these files is
 * no longer applied, but they still reach the "config" service that Laminas Di reads: classes are swapped by
 * Di type aliases. The service manager aliases are kept for earlier versions.
 */
$overrides = [
    \Magento\Setup\Module\ConnectionFactory::class => \Horobyna\Db\Setup\Module\ConnectionFactory::class,
    \Magento\Setup\Validator\DbValidator::class => \Horobyna\Db\Setup\Validator\DbValidator::class,
];

return [
    'dependencies' => [
        'auto' => [
            'types' => array_map(fn ($class) => ['typeOf' => $class], $overrides),
        ],
    ],
    'service_manager' => [
        'aliases' => $overrides,
    ],
];
