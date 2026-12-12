<?php

namespace App\Http\Controllers;

use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $leads = Lead::visibleTo($request->user());

        return view('dashboard', [
            'visitsToday' => SiteVisit::visibleTo($request->user())->where('status', 'SCHEDULED')->whereDate('scheduled_at', today())->count(),
            'bookingsToday' => \App\Models\Booking::whereHas('lead', fn ($query) => $query->visibleTo($request->user()))->where('status', 'CONFIRMED')->whereDate('booking_date', today())->count(),
            'total' => (clone $leads)->count(),
            'today' => (clone $leads)->whereDate('created_at', today())->count(),
            'new' => (clone $leads)->where('status', 'New')->count(),
            'won' => (clone $leads)->where('status', 'Won')->count(),
            'recent' => (clone $leads)->with('assignee')->latest()->limit(8)->get(),
            'sources' => (clone $leads)->select('source')->selectRaw('COUNT(*) as total')->groupBy('source')->orderByDesc('total')->get(),
            'stages' => (clone $leads)->selectRaw('stage as status, COUNT(*) as total')->groupBy('stage')->get(),
            'dueToday' => FollowupTask::visibleTo($request->user())->where('status', 'PENDING')->whereDate('due_at', today())->count(),
            'overdue' => FollowupTask::visibleTo($request->user())->where('status', 'PENDING')->where('due_at', '<', now())->count(),
            'pendingTasks' => FollowupTask::visibleTo($request->user())->with('lead')->where('status', 'PENDING')->orderBy('due_at')->limit(6)->get(),
            'upcomingVisits' => SiteVisit::visibleTo($request->user())->with(['lead', 'project'])->where('status', 'SCHEDULED')->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->limit(6)->get(),
            'booked' => (clone $leads)->where('stage', 'BOOKED')->count(),
            'projects' => Project::visibleTo($request->user())->count(),
        ]);
    }

    public function audit()
    {
        Gate::authorize('manage-company');

        return view('company.audit', ['entries' => DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')->select('audit_logs.*', 'users.name as actor')->orderByDesc('audit_logs.id')->paginate(30)]);
    }
}
