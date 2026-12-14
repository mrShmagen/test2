<?php
// Compatibility loader for existing site scripts. No credentials in Git.
// The actual secret file must be outside www, next to the www directory.
$pvRoot=__DIR__;
while (basename($pvRoot)!=='www' && dirname($pvRoot)!==$pvRoot) $pvRoot=dirname($pvRoot);
if (basename($pvRoot)!=='www') {
    error_log('Pivland: cannot locate hosting www directory');
    http_response_code(503);exit('Сервис временно недоступен.');
}
if (!defined('PV_PRIVATE_DIR')) define('PV_PRIVATE_DIR',dirname($pvRoot).'/private');
$pvConfig=PV_PRIVATE_DIR.'/pass.php';
if (!is_file($pvConfig)||!is_readable($pvConfig)) {
    error_log('Pivland: private site configuration unavailable');
    http_response_code(503);exit('Сервис временно недоступен.');
}
require_once $pvConfig;
unset($pvRoot,$pvConfig);
