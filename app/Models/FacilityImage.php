<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityImage extends Model
{
    protected $fillable = ['facility_id', 'path', 'sort_order'];

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function url(): string
    {
        return route('media', ['path' => $this->path]);
    }
}
