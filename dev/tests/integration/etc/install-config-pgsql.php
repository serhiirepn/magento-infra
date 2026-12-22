<?php
/**
 * PostgreSQL database adapter for Magento
 *
 * Integration test sandbox on the DDEV PostgreSQL service, with Harbuz_Db.
 */
// The tests expect a store without the sample data, whose modules are installed here through composer
$disabledModules = [];
foreach (glob(dirname(__DIR__, 4) . '/vendor/magento/module-*sample-data/etc/module.xml') as $moduleFile) {
    $disabledModules[] = (string)simplexml_load_file($moduleFile)->module['name'];
}

return [
    'db-host' => 'postgres',
    'db-user' => 'db',
    'db-password' => 'db',
    'db-name' => 'magento_integration_tests',
    'db-prefix' => '',
    'disable-modules' => implode(',', $disabledModules),
    'backend-frontname' => 'backend',
    'search-engine' => 'opensearch',
    'opensearch-host' => 'opensearch',
    'opensearch-port' => 9200,
    'opensearch-index-prefix' => 'it_pgsql',
    'admin-user' => \Magento\TestFramework\Bootstrap::ADMIN_NAME,
    'admin-password' => \Magento\TestFramework\Bootstrap::ADMIN_PASSWORD,
    'admin-email' => \Magento\TestFramework\Bootstrap::ADMIN_EMAIL,
    'admin-firstname' => \Magento\TestFramework\Bootstrap::ADMIN_FIRSTNAME,
    'admin-lastname' => \Magento\TestFramework\Bootstrap::ADMIN_LASTNAME,
    'consumers-wait-for-messages' => '0',
];
