<?php
$root=__DIR__;
$destination=dirname(__DIR__).'/crm-mobile/dist/assignment-1.3.1';
if(!is_dir($destination)) mkdir($destination,0777,true);
$path=$destination.'/murugan-crm-1.3.1-server.zip';
$zip=new ZipArchive;
if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Cannot create ZIP');
$count=0;
foreach(['app','config','routes','resources','public','database/migrations'] as $directory) {
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/online-crm/'.$directory,FilesystemIterator::SKIP_DOTS));
    foreach($iterator as $file) {
        if(!$file->isFile()||$file->isLink()) continue;
        $relative=str_replace('\\','/',substr($file->getPathname(),strlen($root.'/online-crm/')));
        if(preg_match('~(^|/)(\.env[^/]*|hot|auth\.json)$|\.(sqlite|log|pem|jks|keystore)$~i',$relative)) throw new RuntimeException('Unexpected private/generated file');
        $zip->addFile($file->getPathname(),$relative);$count++;
    }
}
foreach(['artisan','bootstrap/app.php','bootstrap/providers.php','composer.json','composer.lock','package.json','package-lock.json','vite.config.js','docs/INLINE_ASSIGNMENT_1_3_1.txt','docs/CRUD_VERIFICATION_20261218.txt','docs/CALL_REPORTS_SETUP.sql'] as $relative) {$zip->addFile($root.'/online-crm/'.$relative,$relative);$count++;}
$zip->addFile($root.'/online-crm/docs/INLINE_ASSIGNMENT_1_3_1.txt','READ-FIRST.txt');$count++;
$zip->close();
$verify=new ZipArchive;
if($verify->open($path,ZipArchive::CHECKCONS)!==true||$verify->numFiles!==$count) throw new RuntimeException('Archive verification failed');
echo basename($path).' verified: '.$count.' files, '.filesize($path).' bytes'.PHP_EOL;
