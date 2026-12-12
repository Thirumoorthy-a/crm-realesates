<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Project;
use App\Services\AuditService;
use App\Services\CustomerMergeService;
use App\Services\LeadIntakeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:150']]);
        $query = Customer::whereNull('merged_into_id')->whereHas('leads', fn ($q) => $q->visibleTo($request->user()));
        if (! empty($data['q'])) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$data['q'].'%')->orWhere('phone', 'like', '%'.$data['q'].'%')->orWhere('email', 'like', '%'.$data['q'].'%'));
        }

        return view('customers.index', ['customers' => $query->latest()->paginate(25)->withQueryString()]);
    }

    public function show(Request $request, Customer $customer)
    {
        abort_unless($customer->leads()->visibleTo($request->user())->exists(), 404);

        return view('customers.show', ['customer' => $customer, 'leads' => $customer->leads()->visibleTo($request->user())->with('assignee')->latest()->paginate(20), 'projects' => Project::visibleTo($request->user())->where('is_active', true)->get()]);
    }

    public function update(Request $request, Customer $customer, AuditService $audit)
    {
        abort_unless($request->user()->hasPermission('lead.update') && $customer->leads()->visibleTo($request->user())->exists(), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'alternate_phone' => ['nullable', 'string', 'max:40'], 'whatsapp' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:254'], 'city' => ['nullable', 'string', 'max:100'], 'address' => ['nullable', 'string', 'max:3000'], 'notes' => ['nullable', 'string', 'max:5000']]);
        DB::transaction(function () use ($customer, $data, $audit) {
            $before = $customer->only(array_keys($data));
            $customer->update($data);
            $audit->record('customer.updated', $customer, ['before' => $before, 'after' => $data]);
        });

        return back()->with('notice', 'Customer contact details saved. Lead attribution and original contact snapshots are preserved.');
    }

    public function merge(Request $request, Customer $customer, CustomerMergeService $service)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['target_id' => ['required', 'integer', 'exists:customers,id'], 'reason' => ['required', 'string', 'max:3000']]);
        $service->merge($customer, Customer::findOrFail($data['target_id']), $data['reason']);

        return redirect()->route('customers.show', $data['target_id'])->with('notice', 'Customer identities merged. Existing leads, attribution and payments were retained.');
    }

    public function enquiry(Request $request, Customer $customer)
    {
        Gate::authorize('manage-company');
        abort_if($customer->merged_into_id, 422);
        $data = $request->validate(['project_id' => ['required', Rule::exists('projects', 'id')->where('is_active', true)], 'source' => ['required', Rule::in(config('crm.sources'))], 'reference_lead_id' => ['required', 'integer']]);
        $reference = $customer->leads()->findOrFail($data['reference_lead_id']);
        abort_unless($reference->assignee?->is_active && $reference->assignee->is_available, 422, 'Assign an available executive first.');
        $project = Project::findOrFail($data['project_id']);
        abort_unless($project->teams()->where('teams.id', $reference->team_id)->exists(), 422, 'Map the assigned team to this project first.');
        $lead = DB::transaction(function () use ($customer, $reference, $data) {
            Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($existing = $customer->leads()->where('project_id', $data['project_id'])->whereNotNull('open_identity_key')->first()) {
                return $existing;
            }

            return app(LeadIntakeService::class)->create(['customer_id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone, 'phone_normalized' => $customer->phone_normalized, 'email' => $customer->email ?? '', 'source' => $data['source'], 'project_id' => $data['project_id'], 'team_id' => $reference->team_id, 'assigned_user_id' => $reference->assigned_user_id, 'created_by' => auth()->id(), 'inquiry' => ''], $reference->assignee, auth()->user());
        });

        return redirect()->route('leads.show', $lead)->with('notice', 'Project enquiry opened. Original enquiries retained.');
    }
}
