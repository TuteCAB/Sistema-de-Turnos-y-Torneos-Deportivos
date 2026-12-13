<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Tournaments\ManageRegistrations;
use App\Actions\Tournaments\RecordResult;
use App\Enums\TournamentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MatchResource;
use App\Http\Resources\V1\RegistrationResource;
use App\Http\Resources\V1\TournamentResource;
use App\Models\Standing;
use App\Models\TeamMember;
use App\Models\Tournament;
use App\Models\TournamentCategory;
use App\Models\TournamentMatch;
use App\Models\TournamentRegistration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * @tags Torneos
 */
class TournamentController extends Controller
{
    /**
     * Torneos publicados.
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'sport' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', Rule::in(array_column(TournamentStatus::cases(), 'value'))],
            'club' => ['nullable', 'string', 'max:140'],
        ]);

        return TournamentResource::collection(
            Tournament::public()->with(['club', 'sport', 'categories'])
                ->when($data['sport'] ?? null, fn ($q, $s) => $q->whereHas('sport', fn ($x) => $x->where('slug', $s)))
                ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($data['club'] ?? null, fn ($q, $c) => $q->whereHas('club', fn ($x) => $x->where('slug', $c)))
                ->orderBy('starts_on')->paginate(20)
        );
    }

    /**
     * Detalle de un torneo.
     *
     * @unauthenticated
     */
    public function show(Tournament $tournament): TournamentResource
    {
        $this->ensurePublic($tournament);

        return new TournamentResource($tournament->load(['club', 'sport', 'categories']));
    }

    /**
     * Partidos de una categoría (fixture publicado).
     *
     * @unauthenticated
     */
    public function matches(TournamentCategory $category): AnonymousResourceCollection
    {
        $this->ensurePublished($category);

        return MatchResource::collection(
            TournamentMatch::where('tournament_category_id', $category->id)
                ->with(['stage', 'group', 'home.team', 'away.team', 'facility', 'currentResult'])
                ->orderBy('stage_id')->orderBy('round')->orderBy('position')->get()
        );
    }

    /**
     * Tabla de posiciones de una categoría.
     *
     * @unauthenticated
     */
    public function standings(TournamentCategory $category): JsonResponse
    {
        $this->ensurePublished($category);

        $rows = Standing::whereIn('stage_id', $category->stages()->pluck('id'))
            ->with(['registration.team', 'group'])->orderBy('stage_id')->orderBy('group_id')->orderBy('position')->get()
            ->map(fn (Standing $s) => [
                'group' => $s->group?->name,
                'position' => $s->position,
                'registration_id' => $s->registration_id,
                'name' => $s->registration->displayName(),
                'played' => $s->played, 'won' => $s->won, 'drawn' => $s->drawn, 'lost' => $s->lost,
                'points' => $s->points,
                'sets' => [$s->sets_for, $s->sets_against],
                'games' => [$s->games_for, $s->games_against],
                'score' => [$s->score_for, $s->score_against],
            ]);

        return response()->json(['data' => $rows]);
    }

    /**
     * Inscribirme en una categoría.
     *
     * En parejas o equipos, `partners` son los emails de los demás integrantes (ya registrados);
     * la inscripción queda `incomplete` hasta que todos acepten la invitación.
     */
    public function register(Request $request, TournamentCategory $category, ManageRegistrations $action): JsonResponse
    {
        $this->ensurePublic($category->tournament);
        $data = $request->validate([
            'partners' => ['nullable', 'array', 'max:29'],
            'partners.*' => ['string', 'max:190'],
            'team_name' => ['nullable', 'string', 'max:120'],
        ]);

        $registration = $action->register($request->user(), $category, $data['partners'] ?? [], $data['team_name'] ?? null);

        return (new RegistrationResource($registration->load(['tournament', 'category', 'team.members.user'])))->response()->setStatusCode(201);
    }

    /** Aceptar o rechazar una invitación (`accept`: true / false). */
    public function respondInvitation(Request $request, TournamentRegistration $registration, ManageRegistrations $action): RegistrationResource
    {
        $data = $request->validate(['accept' => ['required', 'boolean']]);
        $invitation = TeamMember::where('team_id', $registration->team_id)->where('user_id', $request->user()->id)->firstOrFail();

        $action->respond($request->user(), $invitation, (bool) $data['accept']);

        return new RegistrationResource($registration->fresh()->load(['tournament', 'category', 'team.members.user']));
    }

    /** Cancelar mi inscripción (solo quien inscribió y mientras la inscripción esté abierta). */
    public function cancelRegistration(Request $request, TournamentRegistration $registration, ManageRegistrations $action): RegistrationResource
    {
        $action->cancel($request->user(), $registration);

        return new RegistrationResource($registration->fresh()->load(['tournament', 'category', 'team.members.user']));
    }

    /**
     * Cargar o corregir un resultado.
     *
     * Requiere permiso de resultados en el club organizador. Pádel/tenis/vóley: `sets` = [[6,4],[6,3]].
     * Fútbol/hockey/básquet: `home`, `away` (y `penalties_winner` en eliminación si empataron).
     * W.O.: `walkover` = `home` | `away`. Para corregir un resultado ya cargado, `reason` es obligatorio.
     */
    public function recordResult(Request $request, TournamentMatch $match, RecordResult $action): MatchResource
    {
        $request->validate([
            'sets' => ['nullable', 'array', 'max:5'],
            'sets.*' => ['array', 'size:2'],
            'home' => ['nullable', 'integer'],
            'away' => ['nullable', 'integer'],
            'penalties_winner' => ['nullable', Rule::in(['home', 'away'])],
            'walkover' => ['nullable', Rule::in(['home', 'away'])],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        $action->record($request->user(), $match, $request->only(['sets', 'home', 'away', 'penalties_winner', 'walkover']), $request->input('reason'));

        return new MatchResource($match->fresh()->load(['stage', 'group', 'home.team', 'away.team', 'facility', 'currentResult']));
    }

    private function ensurePublic(Tournament $tournament): void
    {
        abort_unless($tournament->status->isPublic() && $tournament->club->isActive(), 404);
    }

    private function ensurePublished(TournamentCategory $category): void
    {
        $this->ensurePublic($category->tournament);
        abort_unless($category->fixtureIsPublished(), 404);
    }
}
