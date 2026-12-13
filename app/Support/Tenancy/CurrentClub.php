<?php

namespace App\Support\Tenancy;

use App\Models\Club;
use Spatie\Permission\PermissionRegistrar;

/**
 * Contexto del club (tenant) del request actual. Lo fija el middleware del panel
 * del club y los componentes Livewire del panel. Cuando hay un club fijado, los
 * modelos con el trait BelongsToClub se filtran automáticamente por ese club.
 */
class CurrentClub
{
    private ?Club $club = null;

    public function set(Club $club): void
    {
        $this->club = $club;
        app(PermissionRegistrar::class)->setPermissionsTeamId($club->id);
    }

    public function clear(): void
    {
        $this->club = null;
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
    }

    public function get(): ?Club
    {
        return $this->club;
    }

    public function id(): ?int
    {
        return $this->club?->id;
    }

    public function has(): bool
    {
        return $this->club !== null;
    }
}
