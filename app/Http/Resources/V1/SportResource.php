<?php

namespace App\Http\Resources\V1;

use App\Models\Sport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sport */
class SportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'scoring_type' => $this->scoring_type,
            'default_team_size' => $this->default_team_size,
        ];
    }
}
