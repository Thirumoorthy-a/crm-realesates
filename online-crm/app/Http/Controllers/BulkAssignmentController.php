<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\User;
use App\Services\AssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BulkAssignmentController extends Controller
{
    public function index()
    {
        Gate::authorize('assign-leads');

        return view('leads.bulk', ['executives' => User::assignableTo(auth()->user())->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])->where('is_active', true)->where('is_available', true)->with('team')->get()]);
    }

    public function store(Request $request, AssignmentService $service)
    {
        Gate::authorize('assign-leads');
        $data = $request->validate(['lead_ids' => ['required', 'string', 'max:1500', 'regex:/^[\d,\s]+$/'], 'assigned_user_id' => ['required', 'integer', 'exists:users,id'], 'reason' => ['required', 'string', 'max:3000'], 'idempotency_key' => ['required', 'uuid']]);
        $ids = array_values(array_unique(array_map('intval', preg_split('/[\s,]+/', trim($data['lead_ids']), -1, PREG_SPLIT_NO_EMPTY))));
        abort_unless(count($ids) >= 1 && count($ids) <= 100 && min($ids) > 0, 422, 'Enter between 1 and 100 lead IDs.');
        sort($ids);
        $target = User::findOrFail($data['assigned_user_id']);
        DB::transaction(function () use ($ids, $target, $data, $service, $request) {
            $leads = Lead::visibleTo($request->user())->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($leads->count() === count($ids), 422, 'One or more lead IDs do not exist.');
            foreach ($leads as $lead) {
                $service->assign($lead, $target, $request->user(), $data['reason'], $data['idempotency_key'].':'.$lead->id);
            }
        }, 3);

        return back()->with('notice', count($ids).' leads transferred. Every assignment was recorded.');
    }
}
