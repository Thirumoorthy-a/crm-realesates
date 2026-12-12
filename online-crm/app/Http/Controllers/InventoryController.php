<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\Plot;
use App\Models\Project;
use App\Services\AuditService;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $projects = Project::visibleTo($request->user())->select('id');

        return view('inventory.index', ['plots' => Plot::with('project')->whereIn('project_id', $projects)->latest()->paginate(25), 'projects' => Project::visibleTo($request->user())->where('is_active', true)->get()]);
    }

    public function store(Request $request, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['project_id' => ['required', Rule::exists('projects', 'id')->where('is_active', true)], 'number' => ['required', 'string', 'max:50', Rule::unique('plots')->where('project_id', $request->input('project_id'))->where('phase', $request->input('phase') ?? '')], 'phase' => ['nullable', 'string', 'max:50'], 'area_sqft' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'], 'facing' => ['nullable', 'string', 'max:50'], 'road_width' => ['nullable', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2'], 'price_per_sqft' => ['required', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'], 'total_price' => ['required', 'numeric', 'min:0.01', 'max:99999999999999.99', 'decimal:0,2'], 'notes' => ['nullable', 'string', 'max:5000']]);
        $data['phase'] = $data['phase'] ?? '';
        DB::transaction(function () use ($data, $audit) {
            $plot = Plot::create($data);
            $audit->record('plot.created', $plot, $data);
        });

        return back()->with('notice', 'Plot added.');
    }

    public function bookings(Request $request)
    {
        $leads = Lead::visibleTo($request->user())->select('id');

        return view('inventory.bookings', ['bookings' => Booking::with(['lead', 'plot', 'payments'])->whereIn('lead_id', $leads)->latest()->paginate(15), 'leads' => Lead::visibleTo($request->user())->latest()->limit(100)->get(), 'plots' => Plot::with('project')->where('status', 'Available')->whereIn('project_id', Project::visibleTo($request->user())->select('id'))->limit(200)->get()]);
    }

    public function book(Request $request, BookingService $service)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['lead_id' => ['required', 'integer', 'exists:leads,id'], 'plot_id' => ['required', 'integer', 'exists:plots,id'], 'booking_date' => ['required', 'date', 'before_or_equal:today'], 'booking_amount' => ['required', 'numeric', 'min:0', 'max:99999999999999.99', 'decimal:0,2'], 'total_sale_value' => ['required', 'numeric', 'min:0.01', 'max:99999999999999.99', 'decimal:0,2'], 'idempotency_key' => ['required', 'uuid']]);
        $service->book(Lead::findOrFail($data['lead_id']), Plot::findOrFail($data['plot_id']), collect($data)->except(['lead_id', 'plot_id'])->all(), $request->user());

        return back()->with('notice', 'Booking confirmed. Record collections separately when payment is received.');
    }

    public function payment(Request $request, Booking $booking, BookingService $service)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:99999999999999.99', 'decimal:0,2'], 'paid_on' => ['required', 'date', 'before_or_equal:today'], 'method' => ['required', Rule::in(['Cash', 'Bank transfer', 'UPI', 'Cheque', 'Other'])], 'reference' => ['required', 'string', 'max:150', 'unique:payments,reference'], 'kind' => ['required', Rule::in(['COLLECTION', 'REFUND'])]]);
        $service->payment($booking, $data, $request->user());

        return back()->with('notice', 'Payment recorded.');
    }

    public function cancel(Request $request, Booking $booking, BookingService $service)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['reason' => ['required', 'string', 'max:3000']]);
        $service->cancel($booking, $data['reason']);

        return back()->with('notice', 'Booking cancelled and plot released. Record any refund separately.');
    }
}
