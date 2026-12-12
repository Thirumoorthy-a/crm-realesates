<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\Plot;
use App\Services\AuditService;
use App\Services\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlotStatusController extends Controller
{
    public function update(Request $request, Plot $plot, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['status' => ['required', Rule::in(['Available', 'Reserved', 'Blocked', 'Sold'])], 'reason' => ['required', 'string', 'max:3000']]);
        DB::transaction(function () use ($plot, $data, $audit) {
            $booking = Booking::where('active_plot_id', $plot->id)->first();
            $lead = $booking ? Lead::whereKey($booking->lead_id)->lockForUpdate()->firstOrFail() : null;
            $plot = Plot::whereKey($plot->id)->lockForUpdate()->firstOrFail();
            $booking = Booking::where('active_plot_id', $plot->id)->lockForUpdate()->first();
            if ($data['status'] === 'Sold') {
                if (! $booking || ! $lead || $booking->lead_id !== $lead->id || $booking->status !== 'CONFIRMED') {
                    throw ValidationException::withMessages(['status' => 'A confirmed booking is required to mark a plot sold.']);
                }
                $net = 0;
                foreach ($booking->payments()->get() as $payment) {
                    $net += ($payment->kind === 'REFUND' ? -1 : 1) * Money::cents($payment->amount);
                }
                if ($net < Money::cents($booking->total_sale_value)) {
                    throw ValidationException::withMessages(['status' => 'Full sale value must be collected before marking sold.']);
                }
                $lead->update(['stage' => 'CLOSED_WON', 'status' => 'Won']);
            } elseif ($booking || $plot->status === 'Sold') {
                throw ValidationException::withMessages(['status' => 'Booked or sold plots cannot be released here. Cancel an eligible booking through its register.']);
            }
            $before = $plot->status;
            $plot->update(['status' => $data['status']]);
            $audit->record('plot.status', $plot, ['before' => $before, 'after' => $data['status'], 'reason' => $data['reason']]);
        }, 3);

        return back()->with('notice', 'Plot status updated with audit history.');
    }
}
