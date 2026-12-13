<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSportProfile extends Model
{
    protected $fillable = ['user_id', 'sport_id', 'is_favorite', 'attributes'];

    protected function casts(): array
    {
        return [
            'is_favorite' => 'boolean',
            'attributes' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }
}
