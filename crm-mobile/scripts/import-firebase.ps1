param([Parameter(Mandatory=$true)][string]$GoogleServices)
$ErrorActionPreference='Stop'
$projectDir=Split-Path $PSScriptRoot -Parent
$google=Get-Content -Raw -LiteralPath $GoogleServices | ConvertFrom-Json
$client=$google.client | Where-Object { $_.client_info.android_client_info.package_name -eq 'com.maac.muruganlanddevelopers' } | Select-Object -First 1
if(-not $client){throw 'google-services.json has no client for com.maac.muruganlanddevelopers. Register the matching Android app in Firebase.'}
$config=@{CRM_URL='https://crm.muruganlanddevelopers.com/public';FIREBASE_PROJECT_ID=$google.project_info.project_id;FIREBASE_API_KEY=$client.api_key[0].current_key;FIREBASE_SENDER_ID=$google.project_info.project_number;FIREBASE_ANDROID_APP_ID=$client.client_info.mobilesdk_app_id;FIREBASE_IOS_APP_ID=''}
[IO.File]::WriteAllText((Join-Path $projectDir 'firebase-config.json'),($config | ConvertTo-Json))
& (Join-Path $PSScriptRoot 'configure-firebase.ps1')
if($LASTEXITCODE -and $LASTEXITCODE -ne 0){throw 'Firebase configuration failed.'}
Write-Output 'Android public Firebase configuration imported. Server credentials are separate.'
