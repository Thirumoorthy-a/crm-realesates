<?php
$root = __DIR__;
$destination = dirname(__DIR__).'/crm-mobile/dist/admin-1.3.0';
if (!is_dir($destination)) mkdir($destination, 0777, true);
$files = [
    'app/Http/Controllers/Mobile/AdminController.php',
    'app/Http/Controllers/EmployeeController.php',
    'app/Http/Controllers/TeamController.php',
    'routes/api.php',
    'docs/MOBILE_ADMIN_1_3_INSTALL.txt',
    'docs/CALL_REPORTS_SETUP.sql',
];
$zip = new ZipArchive;
$path = $destination.'/murugan-crm-admin-1.3.0-server.zip';
if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot create server ZIP');
foreach ($files as $file) {
    if (!is_file($root.'/online-crm/'.$file)) throw new RuntimeException('Missing server file: '.$file);
    $zip->addFile($root.'/online-crm/'.$file, $file);
}
$zip->addFile($root.'/online-crm/docs/MOBILE_ADMIN_1_3_INSTALL.txt', 'READ-FIRST.txt');
$zip->close();
$verify = new ZipArchive;
if ($verify->open($path, ZipArchive::CHECKCONS) !== true || $verify->numFiles !== count($files)+1) throw new RuntimeException('Server ZIP verification failed');
echo basename($path).' verified; '.filesize($path).' bytes'.PHP_EOL;
