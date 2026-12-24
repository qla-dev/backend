<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OffboardingCase extends BaseModel
{
    protected $casts = [
        'notice_date' => 'date:Y-m-d',
        'last_day' => 'date:Y-m-d',
        'checklist' => 'array',
        'stage' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
