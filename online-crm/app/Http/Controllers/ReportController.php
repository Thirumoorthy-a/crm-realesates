<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\XlsxWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('report.view'), 403);
        $filters = $this->validatedFilters($request);
        $query = $this->query($request, $filters);
        $totals = (clone $query)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(status = 'New') as new_count")
            ->selectRaw("SUM(status = 'Contacted') as contacted_count")
            ->selectRaw("SUM(status = 'Qualified') as qualified_count")
            ->selectRaw("SUM(status = 'Won') as won_count")
            ->selectRaw("SUM(status = 'Lost') as lost_count")
            ->first();
        $byStatus = (clone $query)->selectRaw('status as label, COUNT(*) as total')->groupBy('status')->orderByDesc('total')->get();
        $bySource = (clone $query)->selectRaw('source as label, COUNT(*) as total')->groupBy('source')->orderByDesc('total')->get();
        $byAssignee = (clone $query)
            ->leftJoin('teams', 'leads.team_id', '=', 'teams.id')
            ->leftJoin('users', 'leads.assigned_user_id', '=', 'users.id')
            ->selectRaw("COALESCE(teams.name, 'Unassigned') as team_name")
            ->selectRaw("COALESCE(users.name, 'Unassigned') as assignee_name")
            ->selectRaw('COUNT(leads.id) as total')
            ->groupBy('teams.name', 'users.name')
            ->orderByDesc('total')
            ->get();

        return view('reports.index', [
            'filters' => $filters,
            'totals' => $totals,
            'byStatus' => $byStatus,
            'bySource' => $bySource,
            'byAssignee' => $byAssignee,
            'sources' => config('crm.sources'),
            'projects' => Project::visibleTo($request->user())->orderBy('name')->get(),
            'teams' => $request->user()->isAdmin() ? Team::orderBy('name')->get() : collect(),
            'members' => $request->user()->isAdmin()
                ? User::whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])->with('team:id,name')->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $query = $this->query($request, $filters)->select('leads.*')
            ->with(['team:id,name', 'assignee:id,name'])->latest('leads.id');
        $filename = "lead-report-{$filters['from']}-to-{$filters['to']}.csv";

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('Could not open report output.');
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Name', 'Phone', 'Email', 'Source', 'Campaign', 'Inquiry', 'Status', 'Team', 'Assigned to', 'Created at']);
            $query->chunk(500, function ($leads) use ($output): void {
                foreach ($leads as $lead) {
                    $values = [
                        $lead->name,
                        $lead->phone,
                        $lead->email,
                        $lead->source,
                        $lead->campaign,
                        $lead->inquiry,
                        $lead->status,
                        $lead->team?->name ?? '',
                        $lead->assignee?->name ?? '',
                        $lead->created_at?->toDateTimeString() ?? '',
                    ];
                    fputcsv($output, array_map($this->safeCsvCell(...), $values));
                }
            });
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function excel(Request $request, XlsxWriter $writer)
    {
        $filters = $this->validatedFilters($request);
        $query = $this->query($request, $filters)->with(['team:id,name', 'assignee:id,name'])->select('leads.*')->orderBy('leads.id');
        $rows = (function () use ($query) {
            yield ['Lead number', 'Name', 'Phone', 'Email', 'Source', 'Campaign', 'Stage', 'Priority', 'Team', 'Executive', 'Created'];
            foreach ($query->lazyById(500, 'leads.id', 'id') as $lead) {
                yield [$lead->lead_number, $lead->name, $lead->phone, $lead->email, $lead->source, $lead->campaign, $lead->stage, $lead->priority, $lead->team?->name, $lead->assignee?->name, $lead->created_at->toDateTimeString()];
            }
        })();

        return response()->download($writer->write($rows), 'leads-'.$filters['from'].'-to-'.$filters['to'].'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
    }

    private function validatedFilters(Request $request): array
    {
        abort_unless($request->user()->hasPermission('report.view'), 403);
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'source' => ['nullable', 'string', 'in:'.implode(',', config('crm.sources'))],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'stage' => ['nullable', Rule::in(config('crm.stages'))],
            'priority' => ['nullable', Rule::in(['Low', 'Medium', 'High', 'Hot'])],
            'campaign' => ['nullable', 'string', 'max:200'],
        ]);
        $validated['from'] ??= now()->startOfMonth()->toDateString();
        $validated['to'] ??= now()->toDateString();
        if ($validated['from'] > $validated['to']) {
            throw ValidationException::withMessages(['from' => 'The start date must be on or before the end date.']);
        }
        if (! $request->user()->isAdmin()) {
            unset($validated['team_id'], $validated['assignee_id']);
        }

        return $validated;
    }

    private function query(Request $request, array $filters): Builder
    {
        $query = Lead::query()->visibleTo($request->user())
            ->whereDate('leads.created_at', '>=', $filters['from'])
            ->whereDate('leads.created_at', '<=', $filters['to']);
        if (! empty($filters['source'])) {
            $query->where('source', $filters['source']);
        }
        if (! empty($filters['team_id'])) {
            $query->where('leads.team_id', $filters['team_id']);
        }
        if (! empty($filters['assignee_id'])) {
            $query->where('assigned_user_id', $filters['assignee_id']);
        }

        foreach (['project_id', 'stage', 'priority', 'campaign'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('leads.'.$field, $filters[$field]);
            }
        }

        return $query;
    }

    private function safeCsvCell(mixed $value): string
    {
        $value = (string) $value;
        if (preg_match('/^[\s]*[=+\-@]/', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
