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
// Only while Harbuz_Db is enabled, so that a MySQL installation with the module disabled keeps the core classes.
// Without app/etc/config.php (fresh install) the module counts as enabled.
$configFile = dirname(__DIR__, 3) . '/app/etc/config.php';
$modules = is_file($configFile) ? ((include $configFile)['modules'] ?? null) : null;
$override = json_decode((string)getenv('MAGENTO_DC__OVERRIDE'), true);
if (is_array($override['modules'] ?? null)) {
    $modules = array_replace((array)$modules, $override['modules']);
}
if (is_array($modules) && empty($modules['Harbuz_Db'])) {
    return [];
}
// MySQL installations next to an enabled Harbuz_Db (the integration test sandboxes): HARBUZ_DB=0 in the
// environment, or an install that disables the module.
if (getenv('HARBUZ_DB') === '0') {
    return [];
}
foreach ($_SERVER['argv'] ?? [] as $arg) {
    if (preg_match('/^--disable-modules=(.*)$/', (string)$arg, $match)
        && in_array('Harbuz_Db', array_map('trim', explode(',', $match[1])), true)) {
        return [];
    }
}

$overrides = [
    \Magento\Setup\Module\ConnectionFactory::class => \Harbuz\Db\Setup\Module\ConnectionFactory::class,
    \Magento\Setup\Validator\DbValidator::class => \Harbuz\Db\Setup\Validator\DbValidator::class,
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
