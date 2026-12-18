<?php
namespace App\Services;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LeadAssignmentInbox
{
    public static function mode(Lead $lead): string
    {
        if (!$lead->assigned_user_id) return 'unassigned';
        $assignment = $lead->latestAssignment;
        if (!$assignment) return 'assigned';
        return in_array($assignment->method, ['round_robin', 'least_active'], true)
            || ($assignment->method === 'initial' && !$assignment->actor_id) ? 'automatic' : 'manual';
    }

    public static function origin(Lead $lead): array
    {
        $enquiry = $lead->latestEnquiry;
        $meta = is_array($enquiry?->metadata) ? $enquiry->metadata : [];
        $referral = is_array($meta['referral'] ?? null) ? $meta['referral'] : [];
        return [
            'page_name' => $meta['meta_page_name'] ?? null,
            'page_id' => $meta['meta_page_id'] ?? null,
            'form_name' => $meta['meta_form_name'] ?? null,
            'form_id' => $meta['meta_form_id'] ?? null,
            'ad_id' => $meta['meta_ad_id'] ?? (($referral['source_type'] ?? '') === 'ad' ? ($referral['source_id'] ?? null) : null),
            'ad_headline' => $referral['headline'] ?? null,
            'campaign' => $enquiry?->campaign ?: $lead->campaign,
            'project' => $lead->project?->name,
            'received_at' => $enquiry?->created_at?->toIso8601String() ?? $lead->created_at?->toIso8601String(),
        ];
    }

    public function summary(User $user): array
    {
        $visible = Lead::visibleTo($user);
        $latest = DB::table('lead_assignments')->selectRaw('MAX(id) AS id')->groupBy('lead_id');
        $assigned = DB::table('lead_assignments as a')->joinSub($latest, 'latest', 'a.id', '=', 'latest.id')
            ->join('leads as l', 'l.id', '=', 'a.lead_id')->whereColumn('l.assigned_user_id', 'a.to_user_id')
            ->whereIn('a.lead_id', (clone $visible)->select('leads.id'))
            ->whereBetween('a.created_at', [today()->startOfDay(), today()->endOfDay()]);
        $auto = fn ($q) => $q->whereIn('a.method', ['round_robin', 'least_active'])->orWhere(fn ($q) => $q->where('a.method', 'initial')->whereNull('a.actor_id'));
        return [
            'ad_leads_today' => (clone $visible)->whereDate('leads.created_at', today())->whereIn('source', ['Facebook Ads', 'Instagram', 'WhatsApp', 'Google Ads'])->count(),
            'ad_assigned_today' => (clone $assigned)->whereIn('l.source', ['Facebook Ads', 'Instagram', 'WhatsApp', 'Google Ads'])->count(),
            'automatic_today' => (clone $assigned)->where($auto)->count(),
            'manual_today' => (clone $assigned)->where(fn ($q) => $q->where('a.method', 'manual')->orWhere(fn ($q) => $q->where('a.method', 'initial')->whereNotNull('a.actor_id')))->count(),
            'unassigned' => (clone $visible)->whereNull('assigned_user_id')->count(),
            'timezone' => config('app.timezone'),
        ];
    }
}
