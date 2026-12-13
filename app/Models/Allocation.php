<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Allocation extends Model
{
    protected $fillable = [
        'receiver_id', 'request_id', 'quantity', 'received_quantity', 'receipt_note', 'received_at',
        'resolution', 'resolution_note', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'receiver_id' => 'integer',
            'received_quantity' => 'integer',
            'received_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'receiver_id');
    }
}
