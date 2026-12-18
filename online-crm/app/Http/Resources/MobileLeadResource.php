<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MobileLeadResource extends JsonResource
{
    public static function metadataObject(mixed $value): object
    {
        $data = is_array($value) ? $value : [];
        if (isset($data['enquiry_details']) && is_array($data['enquiry_details'])) {
            $data['enquiry_details'] = (object) $data['enquiry_details'];
        }

        return (object) $data;
    }

    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['latestEnquiry', 'latestAssignment', 'project']);
        $extra = ['origin' => (object) \App\Services\LeadAssignmentInbox::origin($this->resource),
            'assignment_mode' => \App\Services\LeadAssignmentInbox::mode($this->resource),
            'can_quick_assign' => $request->user()->isAdmin() && $request->user()->hasPermission('lead.assign') && $this->resource->assigned_user_id === null];
        foreach (['next_followup', 'last_contacted_at'] as $field) {
            if ($this->resource->getAttribute($field)) {
                $this->resource->setAttribute($field, Carbon::parse($this->resource->getAttribute($field), config('app.timezone'))->toIso8601String());
            }
        }

        return array_merge($extra, $this->resource->only(['id', 'name', 'phone', 'email', 'source', 'campaign', 'inquiry', 'status', 'stage', 'priority', 'temperature', 'lead_number', 'enquiries_count', 'lost_reason', 'created_at', 'updated_at', 'sync_version', 'project_id', 'budget_min', 'budget_max', 'plot_size', 'preferred_location', 'next_followup', 'last_contacted_at']), ['team' => $this->team?->name, 'assignee' => $this->assignee?->name, 'project' => $this->project?->name, 'meta' => self::metadataObject($this->latestMetaEnquiry?->metadata)]);
    }
}
