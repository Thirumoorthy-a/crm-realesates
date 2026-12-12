<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerMergeService
{
    public function merge(Customer $source, Customer $target, string $reason): void
    {
        DB::transaction(function () use ($source, $target, $reason) {
            $locked = Customer::whereIn('id', [$source->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked[$source->id];
            $target = $locked[$target->id];
            if ($source->id === $target->id || $source->merged_into_id || $target->merged_into_id) {
                throw ValidationException::withMessages(['target_id' => 'Select two distinct active customer identities.']);
            }
            $leads = Lead::where('customer_id', $source->id)->orderBy('id')->lockForUpdate()->get();
            foreach ($leads as $lead) {
                if ($lead->open_identity_key && Lead::where('customer_id', $target->id)->where('project_id', $lead->project_id)->whereNotNull('open_identity_key')->exists()) {
                    throw ValidationException::withMessages(['target_id' => 'Both customers have an open enquiry for the same project. Resolve the duplicate lead before merging identities.']);
                }
                $lead->update(['customer_id' => $target->id]);
            }
            DB::table('bookings')->where('customer_id', $source->id)->update(['customer_id' => $target->id]);
            DB::table('whatsapp_messages')->where('customer_id', $source->id)->update(['customer_id' => $target->id]);
            // Preserve source contact details and consent history; never erase identity records.
            if ($source->whatsapp_opted_out_at) {
                $target->forceFill(['whatsapp_opted_out_at' => $source->whatsapp_opted_out_at])->save();
            }
            $source->forceFill(['merged_into_id' => $target->id])->save();
            app(AuditService::class)->record('customer.merged', $source, ['target_id' => $target->id, 'reason' => $reason, 'lead_ids' => $leads->pluck('id')->all()]);
        });
    }
}
