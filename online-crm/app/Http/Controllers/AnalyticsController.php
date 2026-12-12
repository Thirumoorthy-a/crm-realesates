<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $service)
    {
        abort_unless($request->user()->hasPermission('report.view'), 403);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'source' => ['nullable', Rule::in(config('crm.sources'))], 'project_id' => ['nullable', 'integer'],
            'team_id' => ['nullable', 'integer'], 'executive_id' => ['nullable', 'integer'], 'branch_id' => ['nullable', 'integer'],
            'stage' => ['nullable', Rule::in(config('crm.stages'))], 'priority' => ['nullable', Rule::in(['Low', 'Medium', 'High', 'Hot'])], 'campaign' => ['nullable', 'string', 'max:200'],
        ]);
        $filters['from'] ??= today()->startOfMonth()->toDateString();
        $filters['to'] ??= today()->toDateString();

        return view('reports.analytics', $service->report($request->user(), $filters) + ['filters' => $filters, 'projectsList' => Project::visibleTo($request->user())->get()]);
    }

    public function marketing(Request $request, AnalyticsService $service)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $from = $data['from'] ?? today()->startOfMonth()->toDateString();
        $to = $data['to'] ?? today()->toDateString();

        return view('reports.marketing', ['rows' => $service->marketing($from, $to), 'from' => $from, 'to' => $to, 'campaigns' => DB::table('campaigns')->orderBy('name')->get(), 'mappings' => DB::table('campaign_ad_mappings')->join('campaigns', 'campaigns.id', '=', 'campaign_ad_mappings.campaign_id')->select('campaigns.name', 'campaign_ad_mappings.ad_id')->get()]);
    }

    public function campaign(Request $request)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['name' => ['required', 'string', 'max:200', Rule::unique('campaigns')->where('source', $request->input('source'))], 'source' => ['required', Rule::in(config('crm.sources'))], 'external_id' => ['nullable', 'string', 'max:150']]);
        DB::table('campaigns')->insert($data + ['created_at' => now(), 'updated_at' => now()]);

        return back()->with('notice', 'Campaign recorded. No ad platform connection was made.');
    }

    public function spend(Request $request)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['campaign_id' => ['required', 'exists:campaigns,id'], 'spent_on' => ['required', 'date', 'before_or_equal:today'], 'amount' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999999999.99'], 'reference' => ['required', 'string', 'max:150', 'unique:campaign_spend,reference']]);
        DB::table('campaign_spend')->insert($data + ['created_at' => now(), 'updated_at' => now()]);

        return back()->with('notice', 'Marketing spend recorded.');
    }

    public function mapAd(Request $request)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['campaign_id' => ['required', Rule::exists('campaigns', 'id')->where('source', 'WhatsApp')], 'ad_id' => ['required', 'string', 'max:150', 'unique:campaign_ad_mappings,ad_id']]);
        DB::table('campaign_ad_mappings')->insert($data + ['created_at' => now(), 'updated_at' => now()]);

        return back()->with('notice', 'Ad ID mapped. Future WhatsApp referrals with this ID will use the selected campaign.');
    }
}
