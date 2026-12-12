<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Services\FollowupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class LeadActivityController extends Controller
{
    public function store(Request $request, Lead $lead, FollowupService $followups)
    {
        Gate::authorize('update', $lead);
        $data = $request->validate(['type' => ['required', Rule::in(['Call', 'WhatsApp', 'SMS', 'Email', 'Meeting', 'Other'])], 'outcome' => ['required', Rule::in(['Not reachable', 'Call back requested', 'Interested', 'Not interested', 'Wrong number', 'Already purchased', 'Budget mismatch', 'Other'])], 'remarks' => ['required', 'string', 'max:5000'], 'next_due_at' => ['nullable', 'date', 'after:now']]);
        DB::transaction(function () use ($lead, $data, $followups, $request) {
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            DB::table('lead_activities')->insert(['lead_id' => $lead->id, 'user_id' => $request->user()->id, 'type' => $data['type'], 'outcome' => $data['outcome'], 'remarks' => $data['remarks'], 'created_at' => now()]);
            $lead->forceFill(['disposition' => $data['outcome']])->save();
            if (! empty($data['next_due_at'])) {
                $followups->schedule($lead, ['type' => 'Call', 'due_at' => $data['next_due_at'], 'remarks' => 'Next action after '.$data['type']], $request->user());
            }
        });

        return back()->with('notice', 'Activity recorded permanently.');
    }
}
