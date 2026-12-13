<?php

namespace App\Http\Resources\V1;

use App\Models\Tournament;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Tournament */
class TournamentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $detail = $request->routeIs('api.v1.tournaments.show');

        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'status' => $this->status->value,
            'sport' => new SportResource($this->whenLoaded('sport')),
            'club' => $this->whenLoaded('club', fn () => ['slug' => $this->club->slug, 'name' => $this->club->name, 'city' => $this->club->city]),
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'registration_deadline' => $this->registration_deadline->toIso8601String(),
            'registration_open' => $this->registrationIsOpen(),
            'registration_fee' => $this->registration_fee,
            'participant_type' => $this->participant_type->value,
            'team_size' => $this->team_size,
            'format' => $this->format->value,
            'description' => $this->when($detail, $this->description),
            'rules' => $this->when($detail, $this->rules),
            'location' => $this->when($detail, $this->location),
            'scoring' => $this->when($detail, fn () => [
                'points_win' => $this->setting('points_win'),
                'points_draw' => $this->setting('points_draw'),
                'points_loss' => $this->setting('points_loss'),
                'tiebreakers' => $this->setting('tiebreakers'),
            ]),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'max_participants' => $c->max_participants,
                'used_spots' => $c->usedSpots(),
                'requirements' => $c->requirements,
                'fixture_published' => $c->fixtureIsPublished(),
            ])),
            'url' => route('tournaments.show', $this->resource),
        ];
    }
}
