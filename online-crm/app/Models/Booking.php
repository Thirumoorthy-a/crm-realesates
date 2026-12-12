<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    protected $fillable = ['lead_id', 'customer_id', 'project_id', 'plot_id', 'active_plot_id', 'sales_executive_id', 'booking_date', 'booking_amount', 'total_sale_value', 'status', 'idempotency_key', 'cancellation_reason', 'cancelled_at'];

    protected function casts(): array
    {
        return ['booking_amount' => 'decimal:2', 'total_sale_value' => 'decimal:2', 'booking_date' => 'date', 'cancelled_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function plot(): BelongsTo
    {
        return $this->belongsTo(Plot::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
