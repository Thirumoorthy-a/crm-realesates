<?php
$file=$argv[1]??__DIR__.'/crm-mobile/build/app/outputs/bundle/release/app-release.aab';
$zip=new ZipArchive;if($zip->open($file,ZipArchive::CHECKCONS)!==true)throw new RuntimeException('Invalid bundle archive');
foreach(['BundleConfig.pb','base/manifest/AndroidManifest.xml','base/resources.pb'] as $entry)if($zip->locateName($entry)===false)throw new RuntimeException('Missing bundle component: '.$entry);
if($zip->locateName('base/assets/flutter_assets/kernel_blob.bin')!==false)throw new RuntimeException('Debug kernel included');
$libraries=[];
for($i=0;$i<$zip->numFiles;$i++){
 $name=$zip->getNameIndex($i);
 if(preg_match('~(^|/)(key\.properties|service-account[^/]*\.json|release-signing\.properties)$|\.(jks|keystore)$~i',$name))throw new RuntimeException('Private signing material included');
 if(!preg_match('~^base/lib/(arm64-v8a|x86_64)/[^/]+\.so$~',$name))continue;
 $data=$zip->getFromIndex($i);
 if(substr($data,0,4)!=="\x7fELF"||ord($data[4])!==2||ord($data[5])!==1)throw new RuntimeException('Unsupported native ELF: '.$name);
 $offset=unpack('P',substr($data,32,8))[1];$size=unpack('v',substr($data,54,2))[1];$count=unpack('v',substr($data,56,2))[1];$alignments=[];
 for($n=0;$n<$count;$n++){
  $position=$offset+$n*$size;
  if(unpack('V',substr($data,$position,4))[1]!==1)continue;
  $alignment=unpack('P',substr($data,$position+48,8))[1];$alignments[]=$alignment;
  if($alignment<16384)throw new RuntimeException('Native library lacks 16 KiB LOAD alignment: '.$name);
 }
 if(!$alignments)throw new RuntimeException('Missing native LOAD segments');
 $libraries[$name]=min($alignments);
}
if(count($libraries)<4)throw new RuntimeException('Missing AOT/engine libraries');
$resources=$zip->getFromName('base/resources.pb');
foreach(['crm_alert','ic_stat_crm','google_app_id'] as $name)if(!str_contains($resources,$name))throw new RuntimeException('Missing retained resource: '.$name);
echo json_encode(['bundle'=>basename($file),'bytes'=>filesize($file),'sha256'=>hash_file('sha256',$file),'native_16k_alignment'=>$libraries,'private_signing_material_included'=>false,'debug_kernel_included'=>false],JSON_PRETTY_PRINT).PHP_EOL;
