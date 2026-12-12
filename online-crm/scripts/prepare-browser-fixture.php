<?php
// Dedicated disposable database, never the configured live/local CRM database.
$root=dirname(__DIR__);
$directory=$root.'/storage/app/testing';
if(!is_dir($directory))mkdir($directory,0777,true);
$database=$directory.'/responsive.sqlite';
if(!is_file($database))touch($database);
putenv('APP_ENV=testing');putenv('DB_CONNECTION=sqlite');putenv('DB_DATABASE='.$database);
putenv('CACHE_STORE=array');putenv('QUEUE_CONNECTION=sync');putenv('SESSION_DRIVER=file');
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>$database,'queue.default'=>'sync','cache.default'=>'array']);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true]);
$team=App\Models\Team::firstOrCreate(['name'=>'Browser QA team'],['is_active'=>true]);
$admin=App\Models\User::updateOrCreate(['email'=>'qa-admin@example.test'],['name'=>'QA Administrator','password'=>Illuminate\Support\Facades\Hash::make('Local-QA-2026!'),'role'=>'super_admin','team_id'=>$team->id,'is_active'=>true,'is_available'=>true,'assignment_capacity'=>100]);
$member=App\Models\User::updateOrCreate(['email'=>'qa-member@example.test'],['name'=>'QA Executive','password'=>Illuminate\Support\Facades\Hash::make('Local-QA-2026!'),'role'=>'sales_executive','team_id'=>$team->id,'is_active'=>true,'is_available'=>true,'assignment_capacity'=>100]);
$project=App\Models\Project::firstOrCreate(['code'=>'QA-ONLY'],['name'=>'QA Garden','type'=>'Plots','is_active'=>true,'location'=>'Test location']);$project->teams()->syncWithoutDetaching([$team->id]);
$lead=App\Models\Lead::firstOrCreate(['phone'=>'9876500001'],['name'=>'QA Manual Customer','source'=>'Walk-in','email'=>'qa-customer@example.test','campaign'=>'QA campaign','inquiry'=>str_repeat('Synthetic test note. ',30),'team_id'=>$team->id,'assigned_user_id'=>$member->id]);
$metaLead=App\Models\Lead::firstOrCreate(['phone'=>'9876500002'],['name'=>'QA Facebook Customer','source'=>'Facebook Ads','email'=>'qa-meta@example.test','inquiry'=>'','campaign'=>'','team_id'=>$team->id,'assigned_user_id'=>$member->id]);
Illuminate\Support\Facades\DB::table('lead_enquiries')->updateOrInsert(['lead_id'=>$metaLead->id,'external_id'=>'qa-browser-attribution'],['source'=>'Facebook Ads','metadata'=>json_encode(['meta_page_name'=>'QA Page','meta_form_name'=>'QA Instant Form']),'created_at'=>now(),'updated_at'=>now()]);
App\Models\Company::firstOrCreate(['id'=>1],['name'=>'QA Company']);
App\Models\FollowupTask::firstOrCreate(['lead_id'=>$lead->id,'type'=>'Call'],['assigned_user_id'=>$member->id,'due_at'=>now()->addDay(),'status'=>'PENDING']);
App\Models\SiteVisit::firstOrCreate(['lead_id'=>$lead->id,'project_id'=>$project->id],['assigned_user_id'=>$member->id,'scheduled_at'=>now()->addDay(),'status'=>'SCHEDULED','transport_required'=>false]);
echo "Isolated browser fixture prepared: ".$database.PHP_EOL;
