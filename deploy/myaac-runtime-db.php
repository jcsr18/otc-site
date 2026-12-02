<?php

defined('MYAAC') or die('Direct access not allowed.');

// Include from the local MyAAC config after any database defaults.
$runtimePassword = getenv('MYAAC_RUNTIME_DB_PASSWORD');
$runtimeHost = getenv('MYAAC_RUNTIME_DB_HOST');
$runtimeSchema = getenv('MYAAC_RUNTIME_DB_NAME');
if (!$runtimeHost || !$runtimeSchema || $runtimePassword === false || $runtimePassword === '') {
    throw new RuntimeException('Missing MyAAC runtime database settings.');
}

$config['database_overwrite'] = true;
$config['database_auto_migrate'] = false;
$config['database_type'] = 'mysql';
$config['database_host'] = $runtimeHost;
$config['database_port'] = getenv('MYAAC_RUNTIME_DB_PORT') ?: '3306';
$config['database_name'] = $runtimeSchema;
$config['database_user'] = 'myaac_app';
$config['database_password'] = $runtimePassword;
unset($runtimeHost, $runtimeSchema, $runtimePassword);
