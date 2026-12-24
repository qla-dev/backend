<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HiringEvent extends BaseModel
{
    protected $casts = [
        'stage' => 'integer',
    ];

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(HiringWorkflow::class, 'hiring_workflow_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
