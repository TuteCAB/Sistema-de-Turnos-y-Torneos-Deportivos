<?php

namespace App\Http\Resources\V1;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Reservation */
class ReservationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'status' => $this->isHold() ? 'hold' : ($this->isAwaitingClub() ? 'awaiting_club' : $this->status->value),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'price' => $this->price,
            'currency' => $this->currency,
            'hold_expires_at' => $this->hold_expires_at?->toIso8601String(),
            'notes' => $this->notes,
            'source' => $this->source,
            'cancellation_reason' => $this->cancellation_reason,
            'club' => $this->whenLoaded('club', fn () => ['slug' => $this->club->slug, 'name' => $this->club->name]),
            'facility' => $this->whenLoaded('facility', fn () => ['id' => $this->facility->id, 'name' => $this->facility->name]),
            'sport' => $this->whenLoaded('sport', fn () => $this->sport->slug),
            // Datos del cliente: solo en los listados del club (no en los del jugador).
            'customer' => $this->when($request->routeIs('api.v1.club-reservations.*'), fn () => [
                'name' => $this->customerName(),
                'email' => $this->user?->email,
                'phone' => $this->user?->phone ?? $this->customer_phone,
            ]),
        ];
    }
}
