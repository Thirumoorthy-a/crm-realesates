param([string]$ConfigFile='firebase-config.json',[switch]$AndroidBuild)
$ErrorActionPreference='Stop'
$projectDir=Split-Path $PSScriptRoot -Parent
Set-Location -LiteralPath $projectDir
$configPath=Join-Path $projectDir $ConfigFile
if(-not(Test-Path -LiteralPath $configPath)){throw 'Copy firebase-config.example.json to firebase-config.json and fill public Firebase app configuration first.'}
$config=Get-Content -Raw -LiteralPath $configPath | ConvertFrom-Json
foreach($key in @('FIREBASE_PROJECT_ID','FIREBASE_API_KEY','FIREBASE_SENDER_ID','FIREBASE_ANDROID_APP_ID')){if(-not $config.$key -or $config.$key.StartsWith('COPY_')){throw "Fill $key in the public configuration file."}}
$escape={param($value)[System.Security.SecurityElement]::Escape([string]$value)}
$androidXml='<resources><string name="google_app_id">'+(&$escape $config.FIREBASE_ANDROID_APP_ID)+'</string><string name="gcm_defaultSenderId">'+(&$escape $config.FIREBASE_SENDER_ID)+'</string><string name="google_api_key">'+(&$escape $config.FIREBASE_API_KEY)+'</string><string name="project_id">'+(&$escape $config.FIREBASE_PROJECT_ID)+'</string></resources>'
[System.IO.File]::WriteAllText((Join-Path $projectDir 'android/app/src/main/res/values/firebase.xml'),$androidXml)
$iosPlist='<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd"><plist version="1.0"><dict><key>API_KEY</key><string>'+(&$escape $config.FIREBASE_API_KEY)+'</string><key>GCM_SENDER_ID</key><string>'+(&$escape $config.FIREBASE_SENDER_ID)+'</string><key>PROJECT_ID</key><string>'+(&$escape $config.FIREBASE_PROJECT_ID)+'</string><key>GOOGLE_APP_ID</key><string>'+(&$escape $config.FIREBASE_IOS_APP_ID)+'</string><key>BUNDLE_ID</key><string>com.muruganlanddevelopers.muruganCrm</string><key>IS_GCM_ENABLED</key><true/></dict></plist>'
[System.IO.File]::WriteAllText((Join-Path $projectDir 'ios/Runner/GoogleService-Info.plist'),$iosPlist)
Write-Output 'Firebase public app configuration generated. No service-account credentials belong in this app.'
if($AndroidBuild){flutter build apk --debug "--dart-define-from-file=$ConfigFile";if($LASTEXITCODE -ne 0){throw 'Android build failed.'}}
