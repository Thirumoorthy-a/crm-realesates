<?php

// Run from the project root: php scripts/prepare-mysql-export.php
// Optional connection overrides use CRM_EXPORT_HOST/PORT/USERNAME/PASSWORD.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Services\DatabaseTransferService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

$failureDirectory = null;
set_exception_handler(function (Throwable $exception) use (&$failureDirectory): void {
    if ($failureDirectory && is_dir($failureDirectory)) {
        file_put_contents($failureDirectory.'/failure.log', get_class($exception).': '.$exception->getMessage());
    }
    fwrite(STDERR, 'Export failed. The source was not modified. See the private export failure.log for details.'.PHP_EOL);
    exit(1);
});

if (DB::connection()->getDriverName() !== 'sqlite') {
    throw new RuntimeException('This tool exports the existing SQLite database. It does not overwrite an active MySQL database.');
}
if (DB::table('jobs')->exists()) {
    throw new RuntimeException('Drain pending queue jobs before exporting.');
}
$stamp = date('Ymd_His').'_'.bin2hex(random_bytes(3));
$directory = storage_path('app/private/exports/live_'.$stamp);
if (! mkdir($directory, 0700, true)) {
    throw new RuntimeException('Cannot create private export directory.');
}
$failureDirectory = $directory;
$snapshot = $directory.'/source-backup.sqlite';
DB::connection()->getPdo()->exec('VACUUM INTO '.DB::connection()->getPdo()->quote($snapshot));
config(['database.connections.export_source' => array_replace(config('database.connections.sqlite'), ['url' => null, 'database' => $snapshot])]);
$source = DB::connection('export_source');
$mysql = array_replace(config('database.connections.mysql'), [
    'url' => null, 'host' => getenv('CRM_EXPORT_HOST') ?: '127.0.0.1',
    'port' => getenv('CRM_EXPORT_PORT') ?: '3306', 'database' => 'mysql',
    'username' => getenv('CRM_EXPORT_USERNAME') ?: config('database.connections.mysql.username'),
    'password' => getenv('CRM_EXPORT_PASSWORD') !== false ? getenv('CRM_EXPORT_PASSWORD') : config('database.connections.mysql.password'),
    'timezone' => '+05:30',
]);
config(['database.connections.export_admin' => $mysql]);
$admin = DB::connection('export_admin');
$database = 'crm_transfer_'.$stamp;
$restoreDatabase = 'crm_restore_'.$stamp;
foreach ([$database, $restoreDatabase] as $name) {
    if ($admin->selectOne('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$name])) {
        throw new RuntimeException('Destination already exists; refusing to overwrite.');
    }
    $admin->statement('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}
config(['database.connections.export_target' => array_replace($mysql, ['database' => $database]), 'database.connections.export_restore' => array_replace($mysql, ['database' => $restoreDatabase])]);
$exit = Artisan::call('migrate', ['--database' => 'export_target', '--force' => true]);
if ($exit !== 0) {
    throw new RuntimeException('MySQL migrations failed: '.Artisan::output());
}
$transfer = app(DatabaseTransferService::class);
$report = $transfer->copy($source, DB::connection('export_target'));
$dumpBinary = getenv('CRM_MYSQLDUMP') ?: 'C:/xampp/mysql/bin/mysqldump.exe';
$clientBinary = getenv('CRM_MYSQL_CLIENT') ?: 'C:/xampp/mysql/bin/mysql.exe';
$environment = ['MYSQL_PWD' => (string) $mysql['password']];
$baseArguments = ['--host='.$mysql['host'], '--port='.$mysql['port'], '--user='.$mysql['username'], '--default-character-set=utf8mb4'];
foreach (['real-estate-crm.sql' => [], 'schema-only.sql' => ['--no-data']] as $file => $extra) {
    $process = new Process(array_merge([$dumpBinary], $baseArguments, ['--single-transaction', '--quick', '--skip-add-drop-table', '--skip-add-locks', '--skip-comments', '--skip-disable-keys', '--no-tablespaces', '--hex-blob', '--result-file='.$directory.'/'.$file], $extra, [$database]), base_path(), $environment);
    $process->setTimeout(180);
    $process->mustRun();
}
$restore = new Process(array_merge([$clientBinary], $baseArguments, ['--database='.$restoreDatabase]), base_path(), $environment);
$input = fopen($directory.'/real-estate-crm.sql', 'rb');
try {
    $restore->setInput($input)->setTimeout(180)->mustRun();
} finally {
    fclose($input);
}
$restored = $transfer->verify($source, DB::connection('export_restore'));
$manifest = [
    'created_at' => now()->toIso8601String(), 'source_driver' => 'sqlite',
    'test_server_version' => $admin->selectOne('SELECT VERSION() as version')->version,
    'staging_database' => $database, 'restore_test_database' => $restoreDatabase,
    'tables' => $restored, 'excluded_runtime_tables' => DatabaseTransferService::TRANSIENT,
    'sql_sha256' => hash_file('sha256', $directory.'/real-estate-crm.sql'),
    'snapshot_sha256' => hash_file('sha256', $snapshot),
    'requires_original_app_key' => true,
];
file_put_contents($directory.'/verification.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
file_put_contents(storage_path('app/private/exports/latest.json'), json_encode(['directory' => $directory, 'database' => $database, 'restore_database' => $restoreDatabase], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo 'Export prepared and restored successfully: '.$directory.PHP_EOL;
echo 'Verified '.count($report).' durable tables. Runtime tables are empty; admin hashes retained; remember-me tokens cleared.'.PHP_EOL;
echo 'Database engine used for local verification: '.$manifest['test_server_version'].PHP_EOL;
echo 'Original local database configuration remains unchanged.'.PHP_EOL;
