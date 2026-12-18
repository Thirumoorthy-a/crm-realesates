<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\UpdateLeadRequest;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;

class WorkspaceController extends Controller
{
    private function conflict(Request $r, $model): void
    {
        $r->validate(['expected_updated_at' => ['required', 'date']]);
        abort_unless(Carbon::parse($r->input('expected_updated_at'))->equalTo($model->updated_at), 409, 'This record changed. Reload it before trying again.');
    }

    public function edit(UpdateLeadRequest $r, int $id, AuditService $audit)
    {
        $data = $r->safe()->except(['expected_updated_at', 'expected_version']);

        return DB::transaction(function () use ($r, $id, $audit, $data) {
            $lead = Lead::visibleTo($r->user())->lockForUpdate()->findOrFail($id);
            Gate::authorize('update', $lead);
            $this->conflict($r, $lead);
            if ($r->filled('expected_version')) {
                abort_unless((int) $r->input('expected_version') === (int) $lead->sync_version, 409, 'Record changed. Reload before trying again.');
            }
            if (! empty($data['project_id'])) {
                Project::visibleTo($r->user())->findOrFail($data['project_id']);
                abort_unless(DB::table('project_teams')->where('project_id', $data['project_id'])->where('team_id', $lead->team_id)->exists(), 422, 'Map this project to the assigned team before selecting it.');
            }
            $lead->update($data);
            $audit->record('lead.mobile_edit', $lead, ['fields' => array_keys($data)]);

            return ['saved' => true, 'updated_at' => $lead->fresh()->updated_at];
        });
    }

    public function timeline(Request $r, int $id)
    {
        Lead::visibleTo($r->user())->findOrFail($id);

        return DB::table('lead_activities')->where('lead_id', $id)->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->through(function ($row) {
            $row->created_at = Carbon::parse($row->created_at, config('app.timezone'))->toIso8601String();

            return $row;
        });
    }

    public function customers(Request $r)
    {
        $r->validate(['q' => ['nullable', 'string', 'max:150']]);

        return Customer::whereHas('leads', fn ($q) => $q->visibleTo($r->user()))->when($r->q, fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$r->q.'%')->orWhere('phone', 'like', '%'.$r->q.'%')))->select(['id', 'name', 'phone', 'email', 'city'])->withCount(['leads' => fn ($q) => $q->visibleTo($r->user())])->orderBy('name')->paginate(25);
    }

    public function project(Request $r, int $id)
    {
        return Project::visibleTo($r->user())->findOrFail($id)->only(['id', 'name', 'code', 'type', 'location', 'city', 'district', 'maps_url', 'price_per_sqft', 'approval_reference', 'description', 'amenities', 'is_active']);
    }

    public function reports(Request $r)
    {
        $r->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $q = Lead::visibleTo($r->user())->when($r->from, fn ($q) => $q->whereDate('created_at', '>=', $r->from))->when($r->to, fn ($q) => $q->whereDate('created_at', '<=', $r->to));
        $group = fn ($column) => (clone $q)->select($column, DB::raw('count(*) as total'))->groupBy($column)->get();
        $total = (clone $q)->count();
        $won = (clone $q)->where('status', 'Won')->count();

        return ['total' => $total, 'won' => $won, 'lost' => (clone $q)->where('status', 'Lost')->count(), 'conversion' => $total ? round($won / $total * 100, 1) : 0, 'stages' => $group('stage'), 'sources' => $group('source'), 'priorities' => $group('temperature')];
    }

    public function bookings(Request $r)
    {
        return Booking::whereHas('lead', fn ($q) => $q->visibleTo($r->user()))->with('lead:id,name')->when($r->query('filter') === 'today', fn ($q) => $q->whereDate('booking_date', today()))->when($r->query('filter') === 'month', fn ($q) => $q->whereBetween('booking_date', [now()->startOfMonth(), now()->endOfMonth()]))->where('status', 'CONFIRMED')->select(['id', 'lead_id', 'booking_date', 'total_sale_value', 'status'])->orderByDesc('booking_date')->paginate(25);
    }

    public function team(Request $r)
    {
        abort_unless($r->user()->hasPermission('lead.assign'), 403);

        return User::assignableTo($r->user())->where('is_active', true)->select(['users.id', 'users.name', 'users.team_id', 'users.assignment_capacity'])->with('team:id,name')->withCount(['assignedLeads' => fn ($q) => $q->visibleTo($r->user()), 'assignedLeads as won_count' => fn ($q) => $q->visibleTo($r->user())->where('status', 'Won')])->orderBy('name')->paginate(25);
    }

    public function assign(Request $r, int $id, AssignmentService $service)
    {
        $data = $r->validate(['assigned_user_id' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'min:16', 'max:100']]);
        $lead = Lead::visibleTo($r->user())->findOrFail($id);
        $target = User::assignableTo($r->user())->findOrFail($data['assigned_user_id']);
        $service->assign($lead, $target, $r->user(), ($data['reason'] ?? 'Manual assignment'), $data['idempotency_key']);

        return ['saved' => true];
    }

    public function target(Request $r)
    {
        $month = now()->format('Y-m');

        return ['month' => $month, 'bookings_target' => DB::table('mobile_targets')->where('user_id', $r->user()->id)->where('month', $month)->value('bookings_target'), 'achievement' => Booking::whereHas('lead', fn ($q) => $q->visibleTo($r->user())->where('assigned_user_id', $r->user()->id))->where('status', 'CONFIRMED')->whereBetween('booking_date', [now()->startOfMonth(), now()->endOfMonth()])->count()];
    }

    public function setTarget(Request $r)
    {
        abort_unless($r->user()->hasPermission('lead.assign'), 403);
        $d = $r->validate(['user_id' => ['required', 'integer'], 'month' => ['required', 'date_format:Y-m'], 'bookings_target' => ['required', 'integer', 'min:0', 'max:100000']]);
        User::assignableTo($r->user())->findOrFail($d['user_id']);
        DB::table('mobile_targets')->updateOrInsert(['user_id' => $d['user_id'], 'month' => $d['month']], ['bookings_target' => $d['bookings_target'], 'updated_at' => now(), 'created_at' => now()]);

        return ['saved' => true];
    }

    public function profile(Request $r)
    {
        $d = $r->validate(['name' => ['required', 'string', 'max:150']]);
        $r->user()->update($d);

        return ['saved' => true];
    }

    public function forgot(Request $r)
    {
        $r->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($r->only('email'));

        return ['message' => 'If the account exists, password reset instructions will be emailed.'];
    }
}
