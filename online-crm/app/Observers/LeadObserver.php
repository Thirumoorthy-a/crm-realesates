<?php

namespace App\Observers;

use App\Models\Customer;
use App\Models\Lead;
use App\Services\MobileNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class LeadObserver
{
    public function creating(Lead $lead): void
    {
        $lead->stage ??= match ($lead->status) {
            'Contacted' => 'CONTACTED', 'Qualified' => 'INTERESTED', 'Won' => 'CLOSED_WON', 'Lost' => 'CLOSED_LOST', default => 'NEW'
        };
        if (! $lead->customer_id) {
            $customer = $lead->phone_normalized ? Customer::whereIn('phone_normalized', MobileNumber::variants($lead->phone_normalized))->first() : null;
            $customer ??= $lead->phone_normalized ? Customer::firstOrCreate(['phone_normalized' => $lead->phone_normalized], ['name' => $lead->name ?? '', 'phone' => $lead->phone ?? '', 'email' => $lead->email ?? '']) : Customer::create(['name' => $lead->name ?? '', 'phone' => $lead->phone ?? '', 'email' => $lead->email ?? '']);
            while ($customer->merged_into_id) {
                $customer = Customer::findOrFail($customer->merged_into_id);
            }
            $lead->customer_id = $customer->id;
        }
        $this->identity($lead);
    }

    public function updating(Lead $lead): void
    {
        if (Schema::hasColumn('leads', 'sync_version')) {
            $lead->forceFill(['sync_version' => DB::raw('sync_version + 1')]);
        }
        $this->identity($lead);
    }

    private function identity(Lead $lead): void
    {
        $lead->open_identity_key = in_array($lead->stage, ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'], true) ? null : hash('sha256', $lead->customer_id.':'.($lead->project_id ?? 'none'));
        if ($lead->open_identity_key && Lead::where('open_identity_key', $lead->open_identity_key)->where('id', '!=', $lead->id ?? 0)->exists()) {
            throw ValidationException::withMessages(['project_id' => 'This customer already has an open enquiry for this project. Use the existing enquiry.']);
        }
    }

    public function created(Lead $lead): void
    {
        $lead->forceFill(['lead_number' => 'LD-'.str_pad((string) $lead->id, 6, '0', STR_PAD_LEFT)])->saveQuietly();
        DB::table('lead_enquiries')->insert(['lead_id' => $lead->id, 'source' => $lead->source, 'campaign' => $lead->campaign, 'created_at' => now(), 'updated_at' => now()]);
    }
}
