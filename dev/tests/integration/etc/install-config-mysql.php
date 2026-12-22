<?php
/**
 * Harbuz: integration test sandbox on the DDEV MariaDB service, with Harbuz_Db disabled (the MySQL baseline).
 * Run phpunit with HARBUZ_DB=0 in the environment, see setup/config/autoload/harbuz.global.php.
 */
// The tests expect a store without the sample data, whose modules are installed here through composer
$disabledModules = ['Harbuz_Db'];
foreach (glob(dirname(__DIR__, 4) . '/vendor/magento/module-*sample-data/etc/module.xml') as $moduleFile) {
    $disabledModules[] = (string)simplexml_load_file($moduleFile)->module['name'];
}

return [
    'db-host' => 'db',
    'db-user' => 'root',
    'db-password' => 'root',
    'db-name' => 'magento_integration_tests',
    'db-prefix' => '',
    'disable-modules' => implode(',', $disabledModules),
    'backend-frontname' => 'backend',
    'search-engine' => 'opensearch',
    'opensearch-host' => 'opensearch',
    'opensearch-port' => 9200,
    'opensearch-index-prefix' => 'it_mysql',
    'admin-user' => \Magento\TestFramework\Bootstrap::ADMIN_NAME,
    'admin-password' => \Magento\TestFramework\Bootstrap::ADMIN_PASSWORD,
    'admin-email' => \Magento\TestFramework\Bootstrap::ADMIN_EMAIL,
    'admin-firstname' => \Magento\TestFramework\Bootstrap::ADMIN_FIRSTNAME,
    'admin-lastname' => \Magento\TestFramework\Bootstrap::ADMIN_LASTNAME,
    'consumers-wait-for-messages' => '0',
];
