<?php

namespace App\Http\Resources\V1;

use App\Models\TournamentRegistration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TournamentRegistration */
class RegistrationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->displayName(),
            'status' => $this->status->value,
            'notes' => $this->notes,
            'tournament' => $this->whenLoaded('tournament', fn () => ['slug' => $this->tournament->slug, 'name' => $this->tournament->name, 'status' => $this->tournament->status->value]),
            'category' => $this->whenLoaded('category', fn () => ['id' => $this->category->id, 'name' => $this->category->name]),
            'members' => $this->whenLoaded('team', fn () => $this->team->members->map(fn ($m) => [
                'name' => $m->user->name,
                'role' => $m->role,
                'status' => $m->status,
            ])),
        ];
    }
}
