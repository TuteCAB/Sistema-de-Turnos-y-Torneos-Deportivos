<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Disciplina deportiva. La puntuación y los campos opcionales del perfil del
 * jugador se describen con datos (scoring_config / profile_schema), de modo que
 * agregar una disciplina no requiere modificar el resto de la aplicación.
 *
 * profile_schema: lista de campos [{key, label, type: select|text, options?: [..]}]
 */
class Sport extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'icon', 'scoring_type', 'scoring_config',
        'profile_schema', 'default_team_size', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'scoring_config' => 'array',
            'profile_schema' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    /** @return array<int, array{key:string,label:string,type:string,options?:array<int,string>}> */
    public function profileFields(): array
    {
        return $this->profile_schema ?? [];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
