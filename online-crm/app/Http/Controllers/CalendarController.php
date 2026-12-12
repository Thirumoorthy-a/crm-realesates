<?php

namespace App\Http\Controllers;

use App\Models\FollowupTask;
use App\Models\SiteVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class CalendarController extends Controller
{
    public function index(Request $request)
    {
        abort_if($request->user()->role === 'receptionist', 403);
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $start = Carbon::parse($data['date'] ?? today()->toDateString())->startOfWeek();
        $end = $start->copy()->endOfWeek();
        $tasks = FollowupTask::visibleTo($request->user())->with('lead')->where('status', 'PENDING')->whereBetween('due_at', [$start, $end])->orderBy('due_at')->get()->groupBy(fn ($task) => $task->due_at->toDateString());
        $visits = SiteVisit::visibleTo($request->user())->with(['lead', 'project'])->where('status', 'SCHEDULED')->whereBetween('scheduled_at', [$start, $end])->orderBy('scheduled_at')->get()->groupBy(fn ($visit) => $visit->scheduled_at->toDateString());

        return view('calendar', compact('start', 'end', 'tasks', 'visits'));
    }
}
