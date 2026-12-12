<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Plot;
use App\Models\User;
use App\Notifications\CrmNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function book(Lead $lead, Plot $plot, array $data, User $actor): Booking
    {
        return DB::transaction(function () use ($lead, $plot, $data) {
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $plot = Plot::whereKey($plot->id)->lockForUpdate()->firstOrFail();
            $existing = Booking::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->lead_id !== $lead->id || $existing->plot_id !== $plot->id) {
                    throw ValidationException::withMessages(['booking' => 'Request key is already in use.']);
                }

                return $existing;
            }
            if ($plot->status !== 'Available' || ! $plot->project->is_active) {
                throw ValidationException::withMessages(['plot_id' => 'Plot is not available for booking.']);
            }
            if (! $lead->customer_id || ! $lead->assigned_user_id || ($lead->project_id && $lead->project_id !== $plot->project_id)) {
                throw ValidationException::withMessages(['lead_id' => 'Customer, executive and matching project are required.']);
            }
            if (Money::cents((string) $data['booking_amount']) > Money::cents((string) $data['total_sale_value'])) {
                throw ValidationException::withMessages(['booking_amount' => 'Booking amount exceeds the sale value.']);
            }
            $booking = Booking::create($data + ['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'project_id' => $plot->project_id, 'plot_id' => $plot->id, 'active_plot_id' => $plot->id, 'sales_executive_id' => $lead->assigned_user_id]);
            $plot->update(['status' => 'Booked']);
            $lead->update(['stage' => 'BOOKED', 'status' => 'Qualified', 'project_id' => $plot->project_id]);
            app(AuditService::class)->record('booking.confirmed', $booking, ['plot_id' => $plot->id, 'sale_value' => $data['total_sale_value']]);
            $lead->assignee?->notify(new CrmNotification('Booking confirmed: '.$lead->lead_number, '/bookings'));

            return $booking;
        });
    }

    public function payment(Booking $booking, array $data, User $actor): void
    {
        DB::transaction(function () use ($booking, $data, $actor) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (($data['kind'] === 'COLLECTION' && $booking->status !== 'CONFIRMED') || ($data['kind'] === 'REFUND' && $booking->status !== 'CANCELLED')) {
                throw ValidationException::withMessages(['kind' => 'Collections require a confirmed booking; refunds require cancellation.']);
            }
            $net = 0;
            foreach ($booking->payments()->get() as $payment) {
                $net += ($payment->kind === 'REFUND' ? -1 : 1) * Money::cents($payment->amount);
            }
            $amount = Money::cents((string) $data['amount']);
            if (($data['kind'] === 'REFUND' && $amount > $net) || ($data['kind'] === 'COLLECTION' && $net + $amount > Money::cents($booking->total_sale_value))) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds outstanding sale value or refundable collection.']);
            }
            $payment = Payment::create($data + ['booking_id' => $booking->id, 'created_by' => $actor->id]);
            app(AuditService::class)->record('payment.recorded', $payment, $data);
        });
    }

    public function cancel(Booking $booking, string $reason): void
    {
        DB::transaction(function () use ($booking, $reason) {
            $lead = Lead::whereKey($booking->lead_id)->lockForUpdate()->firstOrFail();
            $plot = Plot::whereKey($booking->plot_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($plot->status === 'Sold') {
                throw ValidationException::withMessages(['booking' => 'A sold plot requires a separate approved sale reversal; it cannot be released by booking cancellation.']);
            }
            if ($booking->status !== 'CONFIRMED') {
                throw ValidationException::withMessages(['booking' => 'Booking already cancelled.']);
            }
            $booking->update(['status' => 'CANCELLED', 'active_plot_id' => null, 'cancellation_reason' => $reason, 'cancelled_at' => now()]);
            $plot->update(['status' => 'Available']);
            if (! Booking::where('lead_id', $lead->id)->where('status', 'CONFIRMED')->exists()) {
                $lead->update(['stage' => 'NEGOTIATION', 'status' => 'Qualified']);
            }
            app(AuditService::class)->record('booking.cancelled', $booking, ['reason' => $reason]);
        });
    }
}
