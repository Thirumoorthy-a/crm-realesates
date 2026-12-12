<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProjectRequest;
use App\Models\Branch;
use App\Models\Project;
use App\Models\Team;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:150']]);

        return view('projects.index', [
            'projects' => Project::visibleTo($request->user())->with(['branch', 'teams'])->when($filters['q'] ?? null, fn ($query, $q) => $query->where('name', 'like', '%'.$q.'%'))->latest()->paginate(15)->withQueryString(),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(),
            'teams' => Team::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function edit(Project $project)
    {
        Gate::authorize('manage-company');

        return view('projects.edit', ['project' => $project->load('teams'), 'branches' => Branch::where('is_active', true)->get(), 'teams' => Team::where('is_active', true)->get()]);
    }

    public function store(SaveProjectRequest $request, AuditService $audit)
    {
        DB::transaction(function () use ($request, $audit) {
            $project = Project::create($request->safe()->except('team_ids'));
            $project->teams()->sync($request->validated('team_ids', []));
            $audit->record('project.created', $project, $project->getAttributes());
        });

        return redirect()->route('projects.index')->with('notice', 'Project created.');
    }

    public function update(SaveProjectRequest $request, Project $project, AuditService $audit)
    {
        DB::transaction(function () use ($request, $project, $audit) {
            $before = $project->getAttributes();
            $before['team_ids'] = $project->teams()->pluck('teams.id')->all();
            $project->update($request->safe()->except('team_ids'));
            $project->teams()->sync($request->validated('team_ids', []));
            $audit->record('project.updated', $project, ['before' => $before, 'after' => $request->validated()]);
        });

        return redirect()->route('projects.index')->with('notice', 'Project updated.');
    }
}
