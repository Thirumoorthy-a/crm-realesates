<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function index()
    {
        Gate::authorize('manage-company');

        return view('company.index', ['company' => Company::find(1), 'branches' => Branch::orderBy('name')->paginate(15)]);
    }

    public function update(Request $request, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:3000'],
            'timezone' => ['required', 'timezone'],
            'currency' => ['required', Rule::in(['INR'])],
            'followup_hours' => ['required', 'integer', 'min:1', 'max:8760'],
            'inactivity_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'distribution_strategy' => ['nullable', Rule::in(['round_robin', 'least_active'])],
            'overdue_sla_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'email_notifications' => ['nullable', 'boolean'],
        ]);
        if ($request->has('inactivity_days')) {
            $data['assignment_settings'] = ['inactivity_days' => (int) ($data['inactivity_days'] ?? 0), 'strategy' => $data['distribution_strategy'] ?? 'round_robin'];
        }
        if ($request->has('overdue_sla_hours')) {
            $data['notification_settings'] = ['overdue_sla_hours' => (int) ($data['overdue_sla_hours'] ?? 24), 'email' => $request->boolean('email_notifications')];
        }
        unset($data['inactivity_days'],$data['distribution_strategy'],$data['overdue_sla_hours'],$data['email_notifications']);
        DB::transaction(function () use ($data, $audit) {
            $company = Company::find(1) ?? new Company;
            $company->id = 1;
            $before = $company->getAttributes();
            $company->fill($data)->save();
            $audit->record('company.updated', $company, ['before' => $before, 'after' => $data]);
        });

        return back()->with('notice', 'Company settings saved.');
    }

    public function storeBranch(Request $request, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'code' => ['required', 'alpha_dash', 'max:30', 'unique:branches,code'], 'city' => ['nullable', 'string', 'max:100'], 'address' => ['nullable', 'string', 'max:3000']]);
        DB::transaction(function () use ($data, $audit) {
            $branch = Branch::create($data);
            $audit->record('branch.created', $branch, $data);
        });

        return back()->with('notice', 'Branch created.');
    }

    public function updateBranch(Request $request, Branch $branch, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'code' => ['required', 'alpha_dash', 'max:30', Rule::unique('branches')->ignore($branch)], 'city' => ['nullable', 'string', 'max:100'], 'address' => ['nullable', 'string', 'max:3000'], 'is_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($data, $branch, $audit) {
            $before = $branch->getAttributes();
            $branch->update($data);
            $audit->record('branch.updated', $branch, ['before' => $before, 'after' => $data]);
        });

        return back()->with('notice', 'Branch updated.');
    }
}
