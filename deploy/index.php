<?php

if (strtolower($_SERVER['HTTP_HOST'] ?? '') !== 'api.talaei.net') {
    http_response_code(403);
    exit;
}

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = '/home/talaeine/domains/talaei.net/medical_appointment';

// Maintenance mode
if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Composer autoloader
require $base.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request
/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';

$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());