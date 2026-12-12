<?php
$root=__DIR__.'/crm-mobile/dist/signed-release-1.1.3';
$files=[];$report=[];
foreach(['arm64-v8a','armeabi-v7a','x86_64'] as $abi){
 $name="murugan-crm-1.1.3-$abi-signed.apk";$path="$root/$name";
 $apk=new ZipArchive;if($apk->open($path,ZipArchive::CHECKCONS)!==true)throw new RuntimeException('Invalid APK archive');
 foreach(["lib/$abi/libapp.so","lib/$abi/libflutter.so"] as $entry)if($apk->locateName($entry)===false)throw new RuntimeException('Missing release AOT/engine library');
 if($apk->locateName('assets/flutter_assets/kernel_blob.bin')!==false)throw new RuntimeException('Debug kernel present');
 $apk->close();$files[]=$name;
 $report[]=hash_file('sha256',$path).'  '.$name;
 echo $name.': '.round(filesize($path)/1048576,1)." MiB; AOT archive verified\n";
}
file_put_contents("$root/SHA256SUMS.txt",implode("\n",$report)."\n");
$files=array_merge($files,['README.md','RELEASE-CERTIFICATE.txt','SHA256SUMS.txt']);
$zip=new ZipArchive;$zip->open(dirname($root).'/murugan-crm-signed-release-1.1.3.zip',ZipArchive::CREATE|ZipArchive::OVERWRITE);
foreach($files as $file)$zip->addFile("$root/$file",$file);$zip->close();
$zip=new ZipArchive;if($zip->open(dirname($root).'/murugan-crm-signed-release-1.1.3.zip',ZipArchive::CHECKCONS)!==true)throw new RuntimeException('Release archive invalid');
if($zip->numFiles!==6)throw new RuntimeException('Unexpected release archive contents');
for($i=0;$i<$zip->numFiles;$i++)if(!in_array($zip->getNameIndex($i),$files,true))throw new RuntimeException('Unexpected file in release archive');
echo "Delivery verified: APKs and public instructions/fingerprints only; no signing secrets.\n";
