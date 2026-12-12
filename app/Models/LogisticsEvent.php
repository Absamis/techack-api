<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'logistics_errand_id',
    'event',
    'external_event_id',
    'payload',
    'occurred_at',
])]
class LogisticsEvent extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * Get the parent logistics errand.
     *
     * @return BelongsTo<LogisticsErrand, self>
     */
    public function errand(): BelongsTo
    {
        return $this->belongsTo(LogisticsErrand::class, 'logistics_errand_id');
    }
}
