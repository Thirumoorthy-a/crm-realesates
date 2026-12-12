<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Plot extends Model
{
    protected $fillable = ['project_id', 'phase', 'number', 'area_sqft', 'facing', 'road_width', 'price_per_sqft', 'total_price', 'status', 'notes'];

    protected function casts(): array
    {
        return ['area_sqft' => 'decimal:2', 'price_per_sqft' => 'decimal:2', 'total_price' => 'decimal:2'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
