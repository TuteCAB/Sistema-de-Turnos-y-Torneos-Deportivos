<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TournamentGroup extends Model
{
    public $timestamps = false;

    protected $fillable = ['stage_id', 'name', 'sequence'];

    public function stage(): BelongsTo
    {
        return $this->belongsTo(TournamentStage::class, 'stage_id');
    }

    public function registrations(): BelongsToMany
    {
        return $this->belongsToMany(TournamentRegistration::class, 'tournament_group_participants', 'group_id', 'registration_id');
    }
}
