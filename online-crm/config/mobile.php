<?php

return ['firebase_project_id' => env('MOBILE_FIREBASE_PROJECT_ID'), 'firebase_credentials' => env('MOBILE_FIREBASE_CREDENTIALS', storage_path('app/private/firebase/service-account.json'))];
