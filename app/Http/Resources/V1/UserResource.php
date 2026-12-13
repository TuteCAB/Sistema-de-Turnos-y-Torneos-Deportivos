<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User — solo para el propio usuario (GET /me). */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'phone' => $this->phone,
            'city' => $this->city,
            'province' => $this->province,
            'notification_preferences' => collect(User::EMAIL_CATEGORIES)->keys()->mapWithKeys(fn ($k) => [$k => $this->wantsEmail($k)]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
