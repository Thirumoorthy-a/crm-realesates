<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadEnquiry extends Model
{
    protected function casts(): array { return ['metadata' => 'array']; }
}
