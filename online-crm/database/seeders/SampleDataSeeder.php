<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\Plot;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Sample data is restricted to local/testing environments.');
        }
        $branch = Branch::firstOrCreate(['code' => 'SAMPLE-CH'], ['name' => '[SAMPLE] Chennai', 'city' => 'Chennai']);
        $team = Team::firstOrCreate(['name' => '[SAMPLE] Sales team'], ['branch_id' => $branch->id]);
        $user = User::firstOrCreate(['email' => 'sample.executive@example.test'], ['name' => '[SAMPLE] Executive', 'role' => 'sales_executive', 'team_id' => $team->id, 'branch_id' => $branch->id, 'password' => Str::random(40), 'is_active' => true]);
        $leader = User::firstOrCreate(['email' => 'sample.leader@example.test'], ['name' => '[SAMPLE] Team leader', 'role' => 'team_leader', 'team_id' => $team->id, 'branch_id' => $branch->id, 'password' => Str::random(40), 'is_active' => true]);
        $team->update(['leader_id' => $leader->id]);
        $project = Project::firstOrCreate(['code' => 'SAMPLE-GARDEN'], ['name' => '[SAMPLE] Garden Estate', 'type' => 'Plots', 'city' => 'Chennai', 'branch_id' => $branch->id, 'price_per_sqft' => '1500.00']);
        $project->teams()->syncWithoutDetaching([$team->id]);
        foreach (['Website', 'Referral', 'Walk-in'] as $index => $source) {
            $lead = Lead::firstOrCreate(['phone_normalized' => '91900000000'.($index + 1)], ['name' => '[SAMPLE] Customer '.($index + 1), 'phone' => '900000000'.($index + 1), 'source' => $source, 'campaign' => '[SAMPLE] Demo', 'inquiry' => 'Development sample only.', 'project_id' => $project->id, 'team_id' => $team->id, 'assigned_user_id' => $user->id]);
            FollowupTask::firstOrCreate(['lead_id' => $lead->id, 'type' => 'Call'], ['assigned_user_id' => $user->id, 'due_at' => $index === 0 ? now()->subHour() : now()->addDays($index), 'remarks' => '[SAMPLE] Follow-up']);
            if ($index === 1) {
                SiteVisit::firstOrCreate(['lead_id' => $lead->id, 'project_id' => $project->id], ['assigned_user_id' => $user->id, 'scheduled_at' => now()->addDays(2), 'notes' => '[SAMPLE] Property tour']);
            }
        }
        Plot::firstOrCreate(['project_id' => $project->id, 'phase' => 'Sample phase', 'number' => 'S-01'], ['area_sqft' => '1200.00', 'price_per_sqft' => '1500.00', 'total_price' => '1800000.00']);
    }
}
