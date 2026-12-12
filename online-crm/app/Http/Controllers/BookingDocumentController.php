<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Company;
use App\Services\AuditService;
use App\Services\Money;
use App\Services\RecordAccess;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingDocumentController extends Controller
{
    public function schedule(Request $request, Booking $booking, RecordAccess $access)
    {
        $access->resolve('booking', $booking->id, $request->user());

        return view('inventory.schedule', ['booking' => $booking->load('lead'), 'instalments' => DB::table('payment_schedules')->where('booking_id', $booking->id)->orderBy('due_on')->get()]);
    }

    public function storeSchedule(Request $request, Booking $booking, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['label' => ['required', 'string', 'max:150'], 'due_on' => ['required', 'date'], 'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999999999.99', 'decimal:0,2']]);
        DB::transaction(function () use ($booking, $data, $audit) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_unless($booking->status === 'CONFIRMED', 422);
            $sum = Money::cents((string) $data['amount']);
            foreach (DB::table('payment_schedules')->where('booking_id', $booking->id)->get() as $row) {
                $sum += Money::cents((string) $row->amount);
            }
            if ($sum > Money::cents($booking->total_sale_value)) {
                throw ValidationException::withMessages(['amount' => 'Planned instalments cannot exceed the total sale value.']);
            }
            DB::table('payment_schedules')->insert($data + ['booking_id' => $booking->id, 'created_at' => now(), 'updated_at' => now()]);
            $audit->record('booking.schedule_added', $booking, $data);
        });

        return back()->with('notice', 'Payment instalment planned. This does not record a collection.');
    }

    public function receipt(Request $request, Booking $booking, RecordAccess $access)
    {
        $access->resolve('booking', $booking->id, $request->user());
        $booking->load(['lead', 'plot', 'payments']);
        $net = 0;
        foreach ($booking->payments as $payment) {
            $net += ($payment->kind === 'REFUND' ? -1 : 1) * Money::cents($payment->amount);
        }
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('defaultFont', 'Helvetica');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('inventory.receipt', ['booking' => $booking, 'company' => Company::find(1), 'net' => Money::formatCents($net)])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output())->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'attachment; filename="booking-'.$booking->id.'.pdf"')->header('Cache-Control', 'private, no-store');
    }
}
