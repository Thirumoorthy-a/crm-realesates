<?php
$root = __DIR__;
$files = [
    'app/Jobs/ProcessWhatsappEvent.php',
    'resources/views/reports/calls-setup.blade.php',
    'app/Http/Controllers/PortalIntegrationController.php',
    'app/Http/Controllers/DashboardController.php',
    'app/Jobs/ProcessIntegrationEvent.php',
    'app/Services/LeadEmailParser.php',
    'app/Console/Commands/FetchLeadEmails.php',
    'bootstrap/app.php', 'config/portals.php', 'config/crm.php',
    'resources/views/company/integration-marketplace.blade.php',
    'resources/views/company/integrations.blade.php',
    'resources/views/dashboard.blade.php',
    'resources/views/leads/index.blade.php',
    'public/crm-workspace.css', 'public/crm-workspace.js',
    'docs/WORKSPACE_PORTALS_INSTALL.txt',
    'app/Http/Controllers/CallReportController.php',
    'app/Http/Controllers/WhatsappController.php',
    'app/Integrations/WhatsappProvider.php',
    'app/Services/WhatsappIngestionService.php',
    'routes/web.php', 'routes/api.php',
    'resources/views/whatsapp/index.blade.php',
    'resources/views/layouts/app.blade.php',
    'resources/views/leads/show.blade.php',
    'resources/views/leads/call-panel.blade.php',
    'resources/views/reports/index.blade.php',
    'resources/views/reports/calls.blade.php',
    'public/crm-calls.js',
    'database/migrations/2026_12_10_000001_create_agent_calls.php',
    'docs/CALL_REPORTS_SETUP.sql', 'docs/CALLS_AND_AD_DROPDOWN_INSTALL.txt',
];
$out = $root.'/crm-mobile/dist';
$zip = new ZipArchive;
$path = $out.'/crm-calls-ad-dropdown-server.zip';
if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { throw new Exception('Archive open failed'); }
foreach ($files as $name) { $zip->addFile($root.'/online-crm/'.$name, $name); }
$zip->close();
$zip->open($path, ZipArchive::CHECKCONS);
foreach ($files as $name) { if (hash('sha256', $zip->getFromName($name)) !== hash_file('sha256', $root.'/online-crm/'.$name)) { throw new Exception('Mismatch '.$name); } }
$zip->close();
echo basename($path).' verified ('.filesize($path)." bytes)\n";
if (in_array('--release', $argv, true)) {
    $dir = $out.'/signed-release-1.2.0';
    if (!is_dir($dir)) { mkdir($dir, 0755, true); }
    $hashes = [];
    foreach (['arm64-v8a', 'armeabi-v7a', 'x86_64'] as $abi) {
        $name = 'murugan-crm-1.2.0-'.$abi.'-signed.apk';
        $target = $dir.'/'.$name;
        copy($root.'/crm-mobile/build/app/outputs/flutter-apk/app-'.$abi.'-release.apk', $target);
        $apk = new ZipArchive; $apk->open($target, ZipArchive::CHECKCONS);
        if ($apk->locateName('lib/'.$abi.'/libapp.so') === false || $apk->locateName('assets/flutter_assets/kernel_blob.bin') !== false) { throw new Exception('Invalid AOT APK'); }
        $apk->close();
        $hashes[] = hash_file('sha256', $target).'  '.$name;
        echo $name.' '.round(filesize($target)/1048576, 1)." MiB\n";
    }
    file_put_contents($dir.'/SHA256SUMS.txt', implode("\n", $hashes)."\n");
    $bundle = new ZipArchive; $bundle->open($out.'/murugan-crm-1.2.0-calls-update.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $bundle->addFile($path, basename($path));
    $bundle->addFile($root.'/online-crm/docs/CALL_REPORTS_SETUP.sql', 'CALL_REPORTS_SETUP.sql');
    $bundle->addFile($root.'/online-crm/docs/CALLS_AND_AD_DROPDOWN_INSTALL.txt', 'INSTALL.txt');
    foreach (glob($dir.'/*') as $file) { $bundle->addFile($file, 'android/'.basename($file)); }
    $bundle->close();
    echo "Combined delivery created. No signing keys or private configuration included.\n";
}
