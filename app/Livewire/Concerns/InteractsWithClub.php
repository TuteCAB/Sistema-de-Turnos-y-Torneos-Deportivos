<?php

namespace App\Livewire\Concerns;

use App\Models\Club;
use App\Support\Tenancy\CurrentClub;
use Illuminate\Support\Facades\Gate;

/**
 * Para componentes Livewire del panel del club. Los requests de actualización de
 * Livewire no pasan por el middleware de la ruta original, así que en CADA request
 * (mount e hydrate) se vuelve a verificar la pertenencia y se fija el contexto.
 *
 * El componente debe declarar:  #[Locked] public Club $club;
 */
trait InteractsWithClub
{
    public function mountInteractsWithClub(): void
    {
        $this->enterClubContext();
    }

    public function hydrateInteractsWithClub(): void
    {
        $this->enterClubContext();
    }

    public function dehydrateInteractsWithClub(): void
    {
        app(CurrentClub::class)->clear();
    }

    /** Si la acción falla, el contexto no debe quedar fijado para lo que siga. */
    public function exceptionInteractsWithClub(): void
    {
        app(CurrentClub::class)->clear();
    }

    protected function enterClubContext(): void
    {
        /** @var Club $club */
        $club = $this->club->fresh() ?? abort(404);
        $this->club = $club;

        Gate::authorize('view', $club);

        app(CurrentClub::class)->set($club);
    }
}
