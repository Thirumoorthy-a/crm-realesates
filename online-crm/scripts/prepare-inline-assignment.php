<?php
// Synthetic fixtures on a fixed disposable SQLite database only.
$root=dirname(__DIR__);
putenv('APP_ENV=testing');putenv('DB_CONNECTION=sqlite');putenv('DB_DATABASE='.$root.'/storage/app/testing/responsive.sqlite');putenv('CACHE_STORE=array');putenv('QUEUE_CONNECTION=sync');
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>$root.'/storage/app/testing/responsive.sqlite']);
Illuminate\Support\Facades\DB::purge('sqlite');Illuminate\Support\Facades\Notification::fake();
$member=App\Models\User::where('email','qa-member@example.test')->firstOrFail();
$name='QA inline '.bin2hex(random_bytes(4));
$waiting=App\Models\Lead::create(['name'=>$name,'phone'=>'98'.random_int(10000000,99999999),'source'=>'WhatsApp','inquiry'=>'Synthetic inline assignment','campaign'=>'QA Green City']);
Illuminate\Support\Facades\DB::table('lead_enquiries')->where('lead_id',$waiting->id)->update(['metadata'=>json_encode(['referral'=>['source_type'=>'ad','source_id'=>'120255654933740547','headline'=>'QA garden ad']])]);
$auto=app(App\Services\LeadIntakeService::class)->create(['name'=>$name.' auto','phone'=>'98'.random_int(10000000,99999999),'source'=>'Facebook Ads','campaign'=>'QA Kuberan','inquiry'=>'Synthetic auto assignment'],$member);
echo json_encode(['waiting'=>$waiting->id,'automatic'=>$auto->id,'name'=>$name,'employee'=>$member->id]);
