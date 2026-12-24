<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HiringWorkflow extends BaseModel
{
    protected $casts = [
        'payload' => 'array',
        'stage' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(HiringEvent::class)->orderBy('id');
    }
}
