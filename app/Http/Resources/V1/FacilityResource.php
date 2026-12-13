<?php

namespace App\Http\Resources\V1;

use App\Models\Facility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Facility */
class FacilityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'type' => $this->type->value,
            'surface' => $this->surface,
            'capacity' => $this->capacity,
            'status' => $this->status->value,
            'base_price' => $this->base_price,
            'currency' => $this->currency,
            'slot_duration_minutes' => $this->slot_duration_minutes,
            'slot_granularity_minutes' => $this->slot_granularity_minutes,
            'features' => $this->featureLabels(),
            'sports' => SportResource::collection($this->whenLoaded('sports')),
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => $i->url())),
        ];
    }
}
