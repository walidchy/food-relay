<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiscrepancyResolution extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'request_id', 'quantity', 'outcome', 'note'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }
}
