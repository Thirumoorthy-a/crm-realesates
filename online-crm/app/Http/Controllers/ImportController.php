<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportLeadsRequest;
use App\Models\User;
use App\Services\LeadImportService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;

class ImportController extends Controller
{
    public function create(Request $request): View
    {
        $user = $request->user();

        return view('leads.import', [
            'sources' => config('crm.sources'),
            'members' => $user->isAdmin()
                ? User::whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])->where('is_active', true)
                    ->whereHas('team', fn ($query) => $query->where('is_active', true))
                    ->with('team:id,name')->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function store(ImportLeadsRequest $request, LeadImportService $importer): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $extension = strtolower($request->file('upload')->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'xls', 'xlsx'], true)) {
            return back()->withInput()->withErrors(['upload' => 'Upload a .csv, .xls, or .xlsx file.']);
        }

        $assignee = $user;
        if ($user->isAdmin()) {
            $assignee = User::query()
                ->whereKey($validated['assignee_id'])
                ->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])
                ->where('is_active', true)
                ->whereHas('team', fn ($query) => $query->where('is_active', true))
                ->first();
            if (! $assignee) {
                return back()->withInput()->withErrors(['assignee_id' => 'Choose an active team member.']);
            }
        }

        try {
            $stats = $importer->import($request->file('upload'), $validated['default_source'], $assignee, $user);
        } catch (RuntimeException $exception) {
            return back()->withInput()->withErrors(['upload' => $exception->getMessage()]);
        } catch (QueryException $exception) {
            Log::error('Lead import database transaction failed.', ['exception' => $exception]);

            return back()->withInput()->withErrors([
                'upload' => 'The database could not finish this import. No partial import was kept; check the file and retry.',
            ]);
        }

        return redirect()->route('leads.index')->with(
            'notice',
            "Import finished: {$stats['imported']} added, {$stats['duplicates']} duplicates skipped, {$stats['invalid']} invalid rows skipped."
        );
    }
}
