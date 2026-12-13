<?php

namespace App\Http\Middleware;

use App\Models\Club;
use App\Support\Tenancy\CurrentClub;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas /club/{club}/...: verifica que el usuario pertenezca al club y fija el
 * contexto de tenant (scope de consultas + "team" de permisos) para el request.
 */
class EnsureClubAccess
{
    public function __construct(private CurrentClub $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $club = $request->route('club');

        if (! $club instanceof Club) {
            abort(404);
        }

        Gate::authorize('view', $club);

        $this->current->set($club);

        try {
            return $next($request);
        } finally {
            $this->current->clear();
        }
    }
}
