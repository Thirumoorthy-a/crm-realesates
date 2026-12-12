<?php
$root=__DIR__.'/crm-mobile/dist/';
foreach(['mobile-backend-update.zip','flutter-source.zip','murugan-crm-delivery.zip'] as $file){
 $z=new ZipArchive;if($z->open($root.$file,ZipArchive::CHECKCONS)!==true)throw new Exception('Invalid archive: '.$file);
 for($i=0;$i<$z->numFiles;$i++){
  $name=$z->getNameIndex($i);
  if(preg_match('~(^|/)(\.env|firebase-config\.json|google-services\.json|GoogleService-Info\.plist|key\.properties)$|service-account[^/]*\.json$|\.(jks|keystore|pem)$~i',$name))throw new Exception('Private/local configuration unexpectedly included: '.$name);
 }
 if($file==='mobile-backend-update.zip')foreach(['vendor/laravel/sanctum/src/HasApiTokens.php','vendor/composer/autoload_psr4.php','MOBILE_WORKSPACE_UPGRADE.sql','app/Http/Controllers/Mobile/WorkspaceController.php','app/Http/Resources/MobileLeadResource.php','database/migrations/2026_11_26_000002_extend_mobile_workspace.php','docs/mobile-openapi.json'] as $name)if($z->locateName($name)===false)throw new Exception('Missing server file: '.$name);
 if($file==='flutter-source.zip')foreach(['crm-mobile/assets/brand/murugan-original.png','crm-mobile/lib/features/workspace/domain/lead_record.freezed.dart','crm-mobile/lib/features/sync/data/offline_store.dart','crm-mobile/docs/UPGRADE_1_1.md','crm-mobile/android/key.properties.example','crm-mobile/config/production.example.json'] as $name)if($z->locateName($name)===false)throw new Exception('Missing source file: '.$name);
 if($file==='mobile-backend-update.zip') {
  foreach(['app/Http/Controllers/LeadDetailController.php','resources/views/leads/show.blade.php','database/migrations/2026_11_26_000001_create_mobile_access_tokens.php','docs/GO_LIVE_DATABASE.sql'] as $name) {
   $entry=$name==='docs/GO_LIVE_DATABASE.sql'?'GO_LIVE_DATABASE.sql':$name;
   if($z->getFromName($entry)!==file_get_contents(__DIR__.'/online-crm/'.$name))throw new Exception('Missing or stale live repair: '.$entry);
  }
  foreach(['public/crm.css','public/crm-responsive.js','resources/views/layouts/app.blade.php','app/Http/Resources/MobileLeadResource.php','app/Http/Controllers/Mobile/CrmController.php'] as $name) {
   if($z->getFromName($name)!==file_get_contents(__DIR__.'/online-crm/'.$name))throw new Exception('Missing or stale fix: '.$name);
  }
  if($z->locateName('READ-FIRST-FIXES.md')===false)throw new Exception('Missing current installation guide');
 }
 if($file==='flutter-source.zip' && $z->getFromName('crm-mobile/lib/features/leads/presentation/call_note.dart')!==file_get_contents(__DIR__.'/crm-mobile/lib/features/leads/presentation/call_note.dart'))throw new Exception('Missing current call note form');
 if($file==='murugan-crm-delivery.zip' && hash('sha256',$z->getFromName('murugan-crm-android-test.apk'))!==hash_file('sha256',$root.'murugan-crm-android-test.apk'))throw new Exception('Stale APK in delivery');
 echo $file.': '.$z->numFiles." entries verified\n";$z->close();
}
