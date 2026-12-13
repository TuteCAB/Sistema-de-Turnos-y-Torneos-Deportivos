<?php

namespace App\Http\Resources\V1;

use App\Models\TournamentMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TournamentMatch */
class MatchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $result = $this->currentResult;

        return [
            'id' => $this->id,
            'stage' => $this->stage?->name,
            'group' => $this->group?->name,
            'round' => $this->round,
            'round_name' => $this->round_name,
            'position' => $this->position,
            'status' => $this->status,
            'home' => $this->home ? ['registration_id' => $this->home->id, 'name' => $this->home->displayName()] : null,
            'away' => $this->away ? ['registration_id' => $this->away->id, 'name' => $this->away->displayName()] : null,
            'winner_registration_id' => $this->winner_registration_id,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'facility' => $this->facility?->name,
            'result' => $result ? [
                'summary' => $result->summary(),
                'score' => $result->score,
                'walkover' => $result->walkover,
                'version' => $result->version,
            ] : null,
        ];
    }
}
