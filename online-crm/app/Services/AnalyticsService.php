<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    public function report(User $user, array $filters): array
    {
        $base = Lead::visibleTo($user);
        foreach (['source', 'project_id', 'team_id', 'stage', 'priority', 'campaign'] as $field) {
            if (! empty($filters[$field])) {
                $base->where('leads.'.$field, $filters[$field]);
            }
        }
        if (! empty($filters['executive_id'])) {
            $base->where('leads.assigned_user_id', $filters['executive_id']);
        }
        if (! empty($filters['branch_id'])) {
            $base->whereHas('team', fn ($q) => $q->where('branch_id', $filters['branch_id']));
        }
        $from = $filters['from'];
        $to = $filters['to'];
        $cohort = (clone $base)->whereDate('leads.created_at', '>=', $from)->whereDate('leads.created_at', '<=', $to);
        $ids = (clone $base)->select('leads.id');
        $tasks = FollowupTask::whereIn('lead_id', clone $ids)->whereDate('due_at', '>=', $from)->whereDate('due_at', '<=', $to);
        $visits = SiteVisit::whereIn('lead_id', clone $ids)->whereDate('scheduled_at', '>=', $from)->whereDate('scheduled_at', '<=', $to);
        $bookings = Booking::whereIn('lead_id', clone $ids)->whereBetween('booking_date', [$from, $to]);
        $paymentQuery = Payment::whereIn('booking_id', Booking::whereIn('lead_id', clone $ids)->select('id'))->whereBetween('paid_on', [$from, $to]);
        $collection = 0;
        $refund = 0;
        $paymentQuery->chunkById(500, function ($payments) use (&$collection, &$refund) {
            foreach ($payments as $payment) {
                if ($payment->kind === 'REFUND') {
                    $refund += Money::cents($payment->amount);
                } else {
                    $collection += Money::cents($payment->amount);
                }
            }
        });
        $value = 0;
        (clone $bookings)->where('status', 'CONFIRMED')->chunkById(500, function ($rows) use (&$value) {
            foreach ($rows as $booking) {
                $value += Money::cents($booking->total_sale_value);
            }
        });
        $count = (clone $cohort)->count();
        $won = (clone $cohort)->where('stage', 'CLOSED_WON')->count();
        $due = (clone $tasks)->count();
        $completed = (clone $tasks)->where('status', 'COMPLETED')->count();
        $metrics = [
            'Leads created in range' => $count,
            'New' => (clone $cohort)->where('stage', 'NEW')->count(),
            'Interested' => (clone $cohort)->where('stage', 'INTERESTED')->count(),
            'Booked stage' => (clone $cohort)->where('stage', 'BOOKED')->count(),
            'Closed won' => $won,
            'Closed lost' => (clone $cohort)->where('stage', 'CLOSED_LOST')->count(),
            'Current conversion (won / cohort)' => ($count ? round($won / $count * 100, 1) : 0).'%',
            'Tasks due in range' => $due,
            'Tasks completed (due-date cohort)' => $completed,
            'Task completion rate' => ($due ? round($completed / $due * 100, 1) : 0).'%',
            'Overdue pending tasks in range' => (clone $tasks)->where('status', 'PENDING')->where('due_at', '<', now())->count(),
            'No pending follow-up scheduled' => (clone $base)->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->whereNotIn('leads.id', FollowupTask::where('status', 'PENDING')->select('lead_id'))->count(),
            'Visits scheduled in range' => (clone $visits)->count(),
            'Visits completed (scheduled-date cohort)' => (clone $visits)->where('status', 'COMPLETED')->count(),
            'Confirmed bookings (booking date)' => (clone $bookings)->where('status', 'CONFIRMED')->count(),
            'Confirmed booking value INR' => Money::formatCents($value),
            'Collections INR (payment date)' => Money::formatCents($collection),
            'Refunds INR (payment date)' => Money::formatCents($refund),
            'Net collections INR' => Money::formatCents($collection - $refund),
        ];
        $age = [];
        foreach ([['0-7 days', 0, 7], ['8-30 days', 8, 30], ['31-90 days', 31, 90], ['Over 90 days', 91, null]] as [$label, $min, $max]) {
            $query = (clone $base)->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->whereDate('leads.created_at', '<=', today()->subDays($min));
            if ($max !== null) {
                $query->whereDate('leads.created_at', '>=', today()->subDays($max));
            }
            $age[$label] = $query->count();
        }

        return [
            'metrics' => $metrics, 'aging' => $age,
            'sources' => (clone $cohort)->selectRaw('source as label, COUNT(*) as total')->groupBy('source')->orderByDesc('total')->get(),
            'projects' => (clone $cohort)->leftJoin('projects', 'projects.id', '=', 'leads.project_id')->selectRaw("COALESCE(projects.name, 'Unspecified') as label, COUNT(leads.id) as total")->groupBy('projects.name')->orderByDesc('total')->get(),
            'teams' => (clone $cohort)->leftJoin('teams', 'teams.id', '=', 'leads.team_id')->selectRaw("COALESCE(teams.name, 'Unassigned') as label, COUNT(leads.id) as total")->groupBy('teams.name')->orderByDesc('total')->get(),
            'executives' => (clone $cohort)->leftJoin('users', 'users.id', '=', 'leads.assigned_user_id')->selectRaw("COALESCE(users.name, 'Unassigned') as label, COUNT(leads.id) as total")->groupBy('users.name')->orderByDesc('total')->limit(25)->get(),
            'lostReasons' => (clone $cohort)->where('stage', 'CLOSED_LOST')->selectRaw("COALESCE(lost_reason, 'Not recorded') as label, COUNT(*) as total")->groupBy('lost_reason')->get(),
        ];
    }

    public function marketing(string $from, string $to): array
    {
        $rows = [];
        foreach (DB::table('campaigns')->orderBy('name')->get() as $campaign) {
            $leads = Lead::where('source', $campaign->source)->where('campaign', $campaign->name)->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to);
            $count = (clone $leads)->count();
            $bookings = Booking::whereIn('lead_id', (clone $leads)->select('id'))->where('status', 'CONFIRMED')->whereBetween('booking_date', [$from, $to])->count();
            $spend = 0;
            foreach (DB::table('campaign_spend')->where('campaign_id', $campaign->id)->whereBetween('spent_on', [$from, $to])->get() as $row) {
                $spend += Money::cents((string) $row->amount);
            }
            $rows[] = ['campaign' => $campaign, 'leads' => $count, 'bookings' => $bookings, 'spend' => Money::formatCents($spend), 'cpl' => $count ? Money::formatCents(intdiv($spend + intdiv($count, 2), $count)) : null, 'cpb' => $bookings ? Money::formatCents(intdiv($spend + intdiv($bookings, 2), $bookings)) : null];
        }

        return $rows;
    }
}
