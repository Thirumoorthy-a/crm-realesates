<?php
require __DIR__.'/package-calls-update.php';
$source = __DIR__.'/crm-mobile/dist/crm-calls-ad-dropdown-server.zip';
$target = __DIR__.'/crm-mobile/dist/crm-workspace-portals-update.zip';
copy($source, $target);
$zip = new ZipArchive;
if ($zip->open($target, ZipArchive::CHECKCONS) !== true) { throw new Exception('Invalid delivery archive'); }
for ($i=0; $i<$zip->numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    if (preg_match('~(^|/)(\.env|key\.properties|firebase-config\.json)$|\.(jks|keystore|pem)$|service-account~i', $name)) { throw new Exception('Private file in delivery'); }
}
$zip->addFile(__DIR__.'/online-crm/docs/WORKSPACE_PORTALS_INSTALL.txt', 'READ-FIRST.txt');
$zip->addFile(__DIR__.'/online-crm/docs/CRUD_VERIFICATION_20261210.txt', 'docs/CRUD_VERIFICATION_20261210.txt');
$zip->close();
echo basename($target).' ready: '.filesize($target)." bytes; application files and instructions only.\n";
