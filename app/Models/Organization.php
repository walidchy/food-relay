<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Organization extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name', 'kind', 'network_id', 'address', 'contact_name', 'contact_phone', 'handoff_instructions', 'contact_version',
    ];

    protected function casts(): array
    {
        return ['contact_version' => 'integer'];
    }

    public function contactDetails(): array
    {
        return $this->only(['address', 'contact_name', 'contact_phone', 'handoff_instructions']);
    }
}
