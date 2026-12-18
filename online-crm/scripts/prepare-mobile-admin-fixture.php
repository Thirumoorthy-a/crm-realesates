<?php
// Only the disposable browser QA SQLite database, never production.
ob_start(); require __DIR__.'/prepare-browser-fixture.php'; ob_end_clean();
Illuminate\Support\Facades\Notification::fake();
$team=App\Models\Team::where('name','Browser QA team')->firstOrFail();
App\Models\User::updateOrCreate(['email'=>'qa-mobile-admin@example.test'],['name'=>'Emulator Admin','password'=>Illuminate\Support\Facades\Hash::make('Local-QA-2026!'),'role'=>'admin','team_id'=>$team->id,'is_active'=>true,'is_available'=>true,'assignment_capacity'=>100]);
$lead=App\Models\Lead::firstOrCreate(['phone'=>'9876500099'],['name'=>'Emulator WhatsApp Buyer','source'=>'WhatsApp','inquiry'=>'Synthetic emulator test','campaign'=>'QA Green City']);
Illuminate\Support\Facades\DB::table('lead_enquiries')->where('lead_id',$lead->id)->update(['metadata'=>json_encode(['referral'=>['source_type'=>'ad','source_id'=>'120255654933740547','headline'=>'QA Green City plots']])]);
echo "Local emulator admin and unassigned WhatsApp fixture ready.\n";
