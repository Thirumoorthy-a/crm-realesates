<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Jobs\SendMobilePush;
use App\Models\FollowupTask;
use App\Models\SiteVisit;
use App\Models\User;
use App\Notifications\CrmNotification;
use App\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AlertsController extends Controller
{
    public function notifications(Request $request)
    {
        return $request->user()->notifications()->latest()->paginate(30);
    }

    public function read(Request $request, string $id)
    {
        $request->user()->notifications()->findOrFail($id)->markAsRead();

        return ['saved' => true];
    }

    public function announce(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['message' => ['required', 'string', 'max:1000']]);
        User::where('is_active', true)->chunkById(100, function ($users) use ($data) {
            foreach ($users as $user) {
                $user->notify(new CrmNotification('Admin announcement: '.$data['message'], '/notifications'));
            }
        });
        app(AuditService::class)->record('mobile.announcement', $request->user(), ['message' => $data['message']]);

        return response()->json(['queued' => true], 202);
    }

    public function reminders(Request $request)
    {
        $user = $request->user();
        $items = [];
        foreach (['followup' => [FollowupTask::class, 'due_at', 'PENDING'], 'visit' => [SiteVisit::class, 'scheduled_at', 'SCHEDULED']] as $kind => [$model,$date,$status]) {
            $rows = $model::where('assigned_user_id', $user->id)->visibleTo($user)->where('status', $status)->orderBy($date)->limit(100)->get();
            foreach ($rows as $row) {
                $due = $row->{$date};
                if (DB::table('mobile_reminder_acks')->where('user_id', $user->id)->where('kind', $kind)->where('record_id', $row->id)->where('scheduled_at', $due)->exists()) {
                    continue;
                }
                $items[] = ['key' => $kind.':'.$row->id, 'kind' => $kind, 'id' => $row->id, 'lead_id' => $row->lead_id, 'due_at' => $due->toIso8601String(), 'title' => $kind === 'followup' ? 'Follow-up due' : 'Site visit due'];
            }
        }
        usort($items, fn ($a, $b) => strcmp($a['due_at'], $b['due_at']));

        return ['data' => array_slice($items, 0, 60)];
    }

    public function ack(Request $request)
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['followup', 'visit'])], 'id' => ['required', 'integer'], 'response' => ['required', Rule::in(['ok', 'cancel'])], 'due_at' => ['required', 'date']]);
        $model = $data['kind'] === 'followup' ? FollowupTask::class : SiteVisit::class;
        $field = $data['kind'] === 'followup' ? 'due_at' : 'scheduled_at';
        $row = $model::where('assigned_user_id', $request->user()->id)->visibleTo($request->user())->findOrFail($data['id']);
        abort_unless($row->{$field}->equalTo(Carbon::parse($data['due_at'])), 422, 'This reminder has been rescheduled. Refresh the app.');
        DB::table('mobile_reminder_acks')->updateOrInsert(['user_id' => $request->user()->id, 'kind' => $data['kind'], 'record_id' => $row->id, 'scheduled_at' => $row->{$field}], ['response' => $data['response'], 'created_at' => now()]);
        SendMobilePush::dispatch($request->user()->id, ['kind' => 'schedule_changed', 'reminder_kind' => $data['kind'], 'record_id' => $row->id, 'lead_id' => $row->lead_id, 'due_at' => $row->{$field}->toIso8601String(), 'active' => '0']);

        return ['saved' => true];
    }
}
