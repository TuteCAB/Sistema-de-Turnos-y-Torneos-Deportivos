<?php

namespace App\Http\Controllers;

use App\Actions\Tournaments\FixtureBuilder;
use App\Enums\TournamentStatus;
use App\Models\Sport;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Listado y página pública de torneos (solo publicados y de clubes activos). */
class TournamentDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'deporte' => ['nullable', 'string', 'max:60'],
            'estado' => ['nullable', 'in:abiertos,en_curso,proximos,finalizados'],
        ]);

        $sport = isset($filters['deporte']) ? Sport::active()->where('slug', $filters['deporte'])->first() : null;
        $state = $filters['estado'] ?? null;

        $tournaments = Tournament::public()->with(['club', 'sport', 'categories'])
            ->when($sport, fn ($q) => $q->where('sport_id', $sport->id))
            ->when($state === 'abiertos', fn ($q) => $q->where('status', TournamentStatus::RegistrationOpen))
            ->when($state === 'en_curso', fn ($q) => $q->where('status', TournamentStatus::InProgress))
            ->when($state === 'proximos', fn ($q) => $q->whereIn('status', [TournamentStatus::Upcoming, TournamentStatus::RegistrationOpen, TournamentStatus::RegistrationClosed]))
            ->when($state === 'finalizados', fn ($q) => $q->where('status', TournamentStatus::Finished))
            ->orderByRaw("FIELD(status, 'registration_open', 'in_progress', 'registration_closed', 'upcoming', 'finished', 'cancelled')")
            ->orderBy('starts_on')
            ->paginate(12)->withQueryString();

        return view('tournaments.index', [
            'tournaments' => $tournaments,
            'sports' => Sport::active()->get(),
            'filters' => ['deporte' => $sport?->slug, 'estado' => $state],
        ]);
    }

    public function show(Request $request, Tournament $tournament): View
    {
        $canManage = $request->user()?->can('manageTournaments', $tournament->club) ?? false;
        if ((! $tournament->status->isPublic() || ! $tournament->club->isActive()) && ! $canManage) {
            abort(404);
        }

        $tournament->load(['club', 'sport', 'categories']);
        $category = $tournament->categories->firstWhere('id', (int) $request->query('categoria')) ?? $tournament->categories->first();

        $published = $category?->fixtureIsPublished() ?? false;
        $stages = $published ? FixtureBuilder::stagesWithMatches($category) : collect();

        return view('tournaments.show', [
            'tournament' => $tournament,
            'category' => $category,
            'stages' => $stages,
            'participants' => $category?->confirmedRegistrations()->with('team')->get() ?? collect(),
            'champion' => $published ? $this->champion($stages) : null,
            'upcoming' => $published
                ? TournamentMatch::where('tournament_category_id', $category->id)->where('status', 'scheduled')->whereNotNull('scheduled_at')
                    ->where('scheduled_at', '>=', now()->subHours(3))->with(['home.team', 'away.team', 'facility'])->orderBy('scheduled_at')->limit(6)->get()
                : collect(),
        ]);
    }

    /** Campeón: ganador de la final, o primero de la tabla si es todos contra todos y terminó. */
    private function champion($stages)
    {
        $last = $stages->last();
        if (! $last) {
            return null;
        }

        if ($last->isKnockout()) {
            $final = $last->matches->sortByDesc('round')->first();

            return $final?->hasResult() ? $final->winner : null;
        }

        if ($last->type === 'round_robin' && $last->matches->where('is_bye', false)->every(fn ($m) => $m->hasResult())) {
            return $last->standings->firstWhere('position', 1)?->registration;
        }

        return null;
    }
}
