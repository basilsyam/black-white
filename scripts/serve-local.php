<?php

// Run from the project root with php scripts/serve-local.php.
// Keep these PHP options scoped to the loopback development server.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
$router = $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
if (! is_file($router)) {
    fwrite(STDERR, "Run composer install first.\n");
    exit(1);
}

$options = [];
if (! extension_loaded('Zend OPcache') && is_file(ini_get('extension_dir').'/php_opcache.dll')) {
    $options = ['-d', 'zend_extension=opcache'];
}

$server = proc_open([
    PHP_BINARY, ...$options,
    '-d', 'opcache.enable_cli=1',
    '-d', 'opcache.validate_timestamps=1',
    '-d', 'opcache.revalidate_freq=0',
    '-S', '127.0.0.1:8000', $router,
], [STDIN, STDOUT, STDERR], $pipes, $root.'/public');

exit(is_resource($server) ? proc_close($server) : 1);
