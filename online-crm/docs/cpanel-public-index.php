<?php

// Optional split layout: this file replaces ONLY the public index.php on hosting.
// Keep the full application outside public_html and set this absolute server path.
// Do not use this override when the domain already points to application/public.
$applicationRoot = '/home/YOUR_CPANEL_USERNAME/real-estate-crm/application';

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

if (! is_file($applicationRoot.'/vendor/autoload.php') || ! is_file($applicationRoot.'/bootstrap/app.php')) {
    http_response_code(503);
    exit('Configure the private application path in the public index.php before enabling this website.');
}
if (file_exists($maintenance = $applicationRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}
require $applicationRoot.'/vendor/autoload.php';
/** @var Application $app */
$app = require_once $applicationRoot.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
