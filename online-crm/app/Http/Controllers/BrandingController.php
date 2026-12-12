<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BrandingController extends Controller
{
    public function store(Request $request, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $company = Company::find(1);
        abort_unless($company, 422, 'Save company details before uploading its logo.');
        $data = $request->validate(['logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $path = $data['logo']->store('branding', 'local');
        abort_unless(is_string($path) && $path !== '', 500);
        try {
            DB::transaction(function () use ($company, $path, $audit) {
                $company->forceFill(['logo_path' => $path])->save();
                $audit->record('company.logo_updated', $company, ['path' => $path]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return back()->with('notice', 'Company logo updated. The selected branding image is public.');
    }

    public function show()
    {
        $company = Company::find(1);
        abort_unless($company?->logo_path && Storage::disk('local')->exists($company->logo_path), 404);

        return Storage::disk('local')->response($company->logo_path, null, ['Cache-Control' => 'no-cache', 'X-Content-Type-Options' => 'nosniff']);
    }
}
