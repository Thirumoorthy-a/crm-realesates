<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Process\Process;

set_exception_handler(function (Throwable $exception): void {
    fwrite(STDERR, 'Deployment build failed: '.$exception->getMessage().PHP_EOL);
    exit(1);
});

$latestPath = storage_path('app/private/exports/latest.json');
if (! is_file($latestPath) || ! is_file(public_path('build/manifest.json'))) {
    throw new RuntimeException('Prepare the verified MySQL export and frontend build first.');
}
$export = json_decode(file_get_contents($latestPath), true, 512, JSON_THROW_ON_ERROR);
$verification = json_decode(file_get_contents($export['directory'].'/verification.json'), true, 512, JSON_THROW_ON_ERROR);
if (! hash_equals($verification['sql_sha256'], hash_file('sha256', $export['directory'].'/real-estate-crm.sql'))) {
    throw new RuntimeException('SQL export checksum does not match its verification report.');
}
$stamp = date('Ymd_His').'_'.bin2hex(random_bytes(3));
$release = storage_path('app/private/deployments/release_'.$stamp);
$application = $release.'/application';
if (! mkdir($application, 0700, true)) {
    throw new RuntimeException('Cannot create release directory.');
}

function copyDeploymentTree(string $source, string $target): void
{
    if (! is_dir($source)) {
        return;
    }
    if (! is_dir($target)) {
        mkdir($target, 0750, true);
    }
    foreach (new DirectoryIterator($source) as $entry) {
        if ($entry->isDot() || $entry->isLink()) {
            continue;
        }
        $destination = $target.'/'.$entry->getFilename();
        if ($entry->isDir()) {
            copyDeploymentTree($entry->getPathname(), $destination);
        } elseif (! copy($entry->getPathname(), $destination)) {
            throw new RuntimeException('Copy failed: '.$entry->getFilename());
        }
    }
}

foreach (['app', 'config', 'resources', 'routes', 'public', 'database/migrations', 'database/seeders', 'database/factories'] as $directory) {
    copyDeploymentTree(base_path($directory), $application.'/'.$directory);
}
foreach (['artisan', 'composer.json', 'composer.lock', '.env.example', '.env.production.example'] as $file) {
    copy(base_path($file), $application.'/'.$file);
}
mkdir($application.'/bootstrap', 0750, true);
foreach (['app.php', 'providers.php'] as $file) {
    copy(base_path('bootstrap/'.$file), $application.'/bootstrap/'.$file);
}
foreach (['bootstrap/cache', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/app/public'] as $directory) {
    if (! is_dir($application.'/'.$directory)) {
        mkdir($application.'/'.$directory, 0750, true);
    }
}
// Private business files are part of the move, but local exports/snapshots are not application files.
foreach (new DirectoryIterator(storage_path('app/private')) as $entry) {
    if ($entry->isDot() || $entry->isLink() || in_array($entry->getFilename(), ['exports', 'deployments'], true)) {
        continue;
    }
    if ($entry->isDir()) {
        copyDeploymentTree($entry->getPathname(), $application.'/storage/app/private/'.$entry->getFilename());
    }
}
copyDeploymentTree(storage_path('app/public'), $application.'/storage/app/public');
if (is_file($application.'/public/hot')) {
    unlink($application.'/public/hot');
}

$environment = ['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'COMPOSER_ALLOW_SUPERUSER' => '1'];
$install = new Process(['composer', 'install', '--no-dev', '--prefer-dist', '--optimize-autoloader', '--no-interaction', '--no-progress', '--no-scripts'], $application, $environment);
$install->setTimeout(600);
$install->mustRun();
foreach ([['package:discover'], ['route:list', '--except-vendor']] as $arguments) {
    $process = new Process(array_merge([PHP_BINARY, 'artisan'], $arguments), $application, $environment);
    $process->setTimeout(120)->mustRun();
}
$requirements = new Process(['composer', 'check-platform-reqs', '--no-dev'], $application, $environment);
$requirements->setTimeout(120)->mustRun();

mkdir($release.'/database-import', 0750, true);
copy($export['directory'].'/real-estate-crm.sql', $release.'/database-import/real-estate-crm.sql');
copy($export['directory'].'/verification.json', $release.'/database-import/verification.json');
copy(base_path('docs/MYSQL_LIVE_MIGRATION.md'), $release.'/MYSQL-MIGRATION.md');
copy(base_path('docs/LIVE_DEPLOYMENT.md'), $release.'/READ-ME-FIRST.md');
copy(base_path('docs/cpanel-public-index.php'), $release.'/cpanel-public-index.php');

$lock = json_decode(file_get_contents($application.'/vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
if ($lock['dev'] ?? false) {
    throw new RuntimeException('Development dependencies were included unexpectedly.');
}
if (is_file($application.'/.env') || is_file($application.'/database/database.sqlite')) {
    throw new RuntimeException('A local secret/configuration or SQLite database entered the application package.');
}

$archive = dirname($release).'/crm-live-upload_'.$stamp.'.zip';
$zip = new ZipArchive;
if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Cannot create archive without overwriting.');
}
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($release, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
$count = 0;
foreach ($files as $entry) {
    if ($entry->isLink()) {
        continue;
    }
    $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($release) + 1));
    if ($entry->isDir()) {
        $zip->addEmptyDir($relative);
    } else {
        $zip->addFile($entry->getPathname(), $relative);
        $count++;
    }
}
if (! $zip->close()) {
    throw new RuntimeException('Cannot finalize archive.');
}
$manifest = ['archive' => $archive, 'release_directory' => $release, 'sha256' => hash_file('sha256', $archive), 'files' => $count, 'bytes' => filesize($archive), 'production_packages' => count($lock['packages'] ?? []), 'sql_sha256' => $verification['sql_sha256'], 'includes_app_key' => false, 'includes_local_env' => false, 'includes_development_dependencies' => false, 'live_deployment_performed' => false];
file_put_contents(dirname($release).'/latest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
