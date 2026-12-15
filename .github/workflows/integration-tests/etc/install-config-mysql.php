<?php // phpcs:ignoreFile

use Yireo\IntegrationTestHelper\Utilities\DisableModules;
use Yireo\IntegrationTestHelper\Utilities\InstallConfig;

$disableModules = (new DisableModules(__DIR__.'/../../../../'))
    ->disableAll()
    ->enableMagento()
    ->disableByPattern('Hyva')
    ->disableByPattern('SampleData')
    ->disableByPattern('Magento_TestModule')
    ->enableByMagentoModuleEnv()
    ->enableByMagentoModuleFolderEnv();

return (new InstallConfig())
    ->setDisableModules($disableModules)
    ->addDb('mysql', (string)getenv('MYSQL_USER'), (string)getenv('MYSQL_PASSWORD'), (string)getenv('MYSQL_DATABASE'))
    ->addRedis('redis')
    ->addElasticSearch('opensearch', 'opensearch', 9200)
    ->get();
