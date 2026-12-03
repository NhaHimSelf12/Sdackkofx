<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Set up /tmp directories for Vercel
$directories = [
    '/tmp/storage/framework/views',
    '/tmp/storage/framework/cache/data',
    '/tmp/storage/logs',
    '/tmp/bootstrap/cache',
];

foreach ($directories as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

// Copy SQLite DB to /tmp if it exists so it is writable (temporary only)
$dbSource = __DIR__.'/../database/database.sqlite';
$dbTemp = '/tmp/database.sqlite';
$dbConnection = $_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? getenv('DB_CONNECTION');

if ($dbConnection === 'sqlite' || empty($dbConnection)) {
    if (file_exists($dbSource) && !file_exists($dbTemp)) {
        copy($dbSource, $dbTemp);
    }
    $_ENV['DB_DATABASE'] = $dbTemp;
    $_SERVER['DB_DATABASE'] = $dbTemp;
}

$_ENV['APP_STORAGE'] = '/tmp/storage';
$_ENV['VIEW_COMPILED_PATH'] = '/tmp/storage/framework/views';
$_SERVER['APP_STORAGE'] = '/tmp/storage';
$_SERVER['VIEW_COMPILED_PATH'] = '/tmp/storage/framework/views';

// Override bootstrap cache paths for Vercel
$_ENV['APP_SERVICES_CACHE'] = '/tmp/bootstrap/cache/services.php';
$_ENV['APP_PACKAGES_CACHE'] = '/tmp/bootstrap/cache/packages.php';
$_ENV['APP_CONFIG_CACHE'] = '/tmp/bootstrap/cache/config.php';
$_ENV['APP_ROUTES_CACHE'] = '/tmp/bootstrap/cache/routes.php';
$_ENV['APP_EVENTS_CACHE'] = '/tmp/bootstrap/cache/events.php';

require __DIR__.'/../vendor/autoload.php';

try {
    $app = require_once __DIR__.'/../bootstrap/app.php';
    $app->useStoragePath('/tmp/storage');
    $app->handleRequest(Request::capture());
} catch (\Throwable $e) {
    http_response_code(500);
    $debug = filter_var($_ENV['APP_DEBUG'] ?? $_SERVER['APP_DEBUG'] ?? getenv('APP_DEBUG'), FILTER_VALIDATE_BOOLEAN);
    if ($debug) {
        echo '<h1>Application Error</h1>';
        echo '<pre>'.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8').'</pre>';
        echo '<pre>'.htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8').'</pre>';
    } else {
        echo '<h1>500 · Server Error</h1><p>Something went wrong. Please try again later.</p>';
    }
}
