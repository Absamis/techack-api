<?php

namespace App\Http\Resources;

use App\Models\LogisticsEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LogisticsEvent
 */
class LogisticsEventResource extends JsonResource
{
    /**
     * Transform the logistics event into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'external_event_id' => $this->external_event_id,
            'occurred_at' => ($this->occurred_at ?? $this->created_at)?->toISOString(),
        ];
    }
}
