<?php

namespace App\Http\Resources\V1;

use App\Models\Club;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Club */
class ClubResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'address' => $this->address,
            'city' => $this->city,
            'province' => $this->province,
            'phone' => $this->phone,
            'email' => $this->email,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'sports' => SportResource::collection($this->whenLoaded('sports')),
            'facilities_count' => $this->whenCounted('facilities'),
            'booking' => $this->when($request->routeIs('api.v1.clubs.show'), fn () => [
                'max_advance_days' => $this->bookingSettings()['max_advance_days'],
                'min_notice_minutes' => $this->bookingSettings()['min_notice_minutes'],
                'hold_minutes' => $this->bookingSettings()['hold_minutes'],
                'auto_confirm' => $this->bookingSettings()['auto_confirm'],
            ]),
            'cancellation_policy' => $this->when($request->routeIs('api.v1.clubs.show'), fn () => $this->cancellationPolicy()),
            'url' => route('clubs.show', $this->resource),
        ];
    }
}
