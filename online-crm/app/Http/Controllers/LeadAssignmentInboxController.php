<?php
namespace App\Http\Controllers;
use App\Models\Lead;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\LeadAssignmentInbox;
use Illuminate\Http\Request;

class LeadAssignmentInboxController extends Controller
{
    public function summary(Request $request, LeadAssignmentInbox $inbox)
    {
        abort_unless($request->user()->isAdmin() && $request->user()->hasPermission('lead.assign'), 403);
        return $inbox->summary($request->user());
    }

    public function assign(Request $request, Lead $lead, AssignmentService $service)
    {
        abort_unless($request->user()->isAdmin() && $request->user()->hasPermission('lead.assign'), 403);
        $data = $request->validate(['assigned_user_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'string', 'min:16', 'max:100']]);
        $target = User::assignableTo($request->user())->findOrFail($data['assigned_user_id']);
        $service->assign($lead, $target, $request->user(), 'Assigned from lead inbox', $data['idempotency_key'], true);
        return $request->is('api/*') ? response()->json(['saved' => true]) : back()->with('notice', 'Lead assigned.');
    }
}
