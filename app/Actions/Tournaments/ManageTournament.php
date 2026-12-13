<?php

namespace App\Actions\Tournaments;

use App\Enums\ParticipantType;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\Club;
use App\Models\Tournament;
use App\Models\TournamentCategory;
use App\Models\User;
use App\Support\Audit;
use App\Support\UniqueSlug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Alta y edición de torneos y categorías, y sus cambios de estado. */
class ManageTournament
{
    /** @param  array<string, mixed>  $input */
    public function save(User $actor, Club $club, array $input, ?Tournament $tournament = null): Tournament
    {
        Gate::forUser($actor)->authorize('manageTournaments', $club);
        if ($tournament && $tournament->club_id !== $club->id) {
            throw new LogicException('El torneo no pertenece a este club.');
        }

        $clubSports = $club->sports()->pluck('sports.id')->all();

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'min:3', 'max:140'],
            'sport_id' => ['required', 'integer', Rule::in($clubSports)],
            'description' => ['nullable', 'string', 'max:3000'],
            'rules' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:190'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'registration_deadline' => ['required', 'date_format:Y-m-d H:i', 'before_or_equal:'.($input['starts_on'] ?? '').' 23:59'],
            'registration_fee' => ['nullable', 'numeric', 'between:0,9999999'],
            'participant_type' => ['required', Rule::enum(ParticipantType::class)],
            'team_size' => ['required', 'integer', 'between:1,30'],
            'format' => ['required', Rule::enum(TournamentFormat::class)],
            'settings.points_win' => ['required', 'integer', 'between:0,10'],
            'settings.points_draw' => ['required', 'integer', 'between:0,10'],
            'settings.points_loss' => ['required', 'integer', 'between:0,10'],
            'settings.groups_count' => ['required', 'integer', 'between:1,16'],
            'settings.qualifiers_per_group' => ['required', 'integer', 'between:1,8'],
            'settings.tiebreakers' => ['required', 'array', 'min:1'],
            'settings.tiebreakers.*' => ['distinct', Rule::in(array_keys(Tournament::TIEBREAKERS))],
        ], [
            'sport_id.in' => 'Elegí una disciplina que ofrezca el club.',
            'registration_deadline.before_or_equal' => 'El cierre de inscripción tiene que ser antes del inicio del torneo.',
        ], [
            'name' => 'nombre', 'sport_id' => 'disciplina', 'starts_on' => 'fecha de inicio', 'ends_on' => 'fecha de finalización',
            'registration_deadline' => 'cierre de inscripción', 'registration_fee' => 'precio de inscripción',
            'participant_type' => 'modalidad', 'team_size' => 'integrantes por equipo', 'format' => 'formato',
            'settings.groups_count' => 'cantidad de grupos', 'settings.qualifiers_per_group' => 'clasificados por grupo',
        ])->after(function ($v) use ($input) {
            $type = ParticipantType::tryFrom($input['participant_type'] ?? '');
            $size = (int) ($input['team_size'] ?? 0);
            if ($type === ParticipantType::Individual && $size !== 1) {
                $v->errors()->add('team_size', 'En modalidad individual el equipo es de 1.');
            }
            if ($type === ParticipantType::Pair && $size !== 2) {
                $v->errors()->add('team_size', 'Una pareja tiene 2 integrantes.');
            }
            if ($type === ParticipantType::Team && $size < 2) {
                $v->errors()->add('team_size', 'Un equipo tiene al menos 2 integrantes.');
            }
        })->validate();

        if ($tournament && $tournament->registrations()->exists()) {
            foreach (['sport_id', 'participant_type', 'team_size'] as $locked) {
                if ((string) $tournament->getRawOriginal($locked) !== (string) $data[$locked]) {
                    throw ValidationException::withMessages([$locked => 'No se puede cambiar la disciplina ni la modalidad con inscripciones hechas.']);
                }
            }
        }
        if ($tournament && $tournament->categories()->where('fixture_status', '!=', 'none')->exists()
            && $tournament->format->value !== $data['format']) {
            throw ValidationException::withMessages(['format' => 'No se puede cambiar el formato con fixtures generados.']);
        }

        return DB::transaction(function () use ($club, $actor, $data, $tournament) {
            $isNew = ! $tournament;
            $tournament ??= new Tournament;
            $tournament->fill(collect($data)->except(['sport_id', 'settings'])->all());
            $tournament->sport_id = (int) $data['sport_id'];
            $tournament->settings = [
                'points_win' => (int) $data['settings']['points_win'],
                'points_draw' => (int) $data['settings']['points_draw'],
                'points_loss' => (int) $data['settings']['points_loss'],
                'groups_count' => (int) $data['settings']['groups_count'],
                'qualifiers_per_group' => (int) $data['settings']['qualifiers_per_group'],
                'tiebreakers' => array_values($data['settings']['tiebreakers']),
            ];
            $tournament->club_id = $club->id;

            if ($isNew) {
                $tournament->created_by = $actor->id;
                $tournament->slug = UniqueSlug::for(Tournament::withoutGlobalScopes(), $data['name']);
            }
            $tournament->save();

            Audit::record($isNew ? 'tournament.created' : 'tournament.updated', $tournament, null, ['name' => $tournament->name], $club->id);

            return $tournament;
        });
    }

    /** @param  array<string, mixed>  $input */
    public function saveCategory(User $actor, Tournament $tournament, array $input, ?TournamentCategory $category = null): TournamentCategory
    {
        Gate::forUser($actor)->authorize('manageTournaments', $tournament->club);
        if ($category && $category->tournament_id !== $tournament->id) {
            throw new LogicException('La categoría no pertenece a este torneo.');
        }
        if (in_array($tournament->status, [TournamentStatus::Finished, TournamentStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['category' => 'El torneo ya terminó.']);
        }

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:80', Rule::unique('tournament_categories', 'name')->where('tournament_id', $tournament->id)->ignore($category?->id)],
            'max_participants' => ['required', 'integer', 'between:2,128'],
            'requirements' => ['nullable', 'string', 'max:300'],
        ], ['name.unique' => 'Ya hay una categoría con ese nombre.'], ['name' => 'nombre', 'max_participants' => 'cupo', 'requirements' => 'requisitos'])->validate();

        if ($category && (int) $data['max_participants'] < $category->usedSpots()) {
            throw ValidationException::withMessages(['max_participants' => 'El cupo no puede ser menor que las inscripciones actuales ('.$category->usedSpots().').']);
        }

        $category ??= new TournamentCategory(['sort_order' => $tournament->categories()->count()]);
        $category->fill($data);
        $category->tournament_id = $tournament->id;
        $category->save();

        Audit::record('tournament.category_saved', $category, null, $data, $tournament->club_id);

        return $category;
    }

    public function deleteCategory(User $actor, Tournament $tournament, TournamentCategory $category): void
    {
        Gate::forUser($actor)->authorize('manageTournaments', $tournament->club);
        if ($category->tournament_id !== $tournament->id) {
            throw new LogicException('La categoría no pertenece a este torneo.');
        }
        if ($category->registrations()->whereIn('status', RegistrationStatus::ACTIVE)->exists()) {
            throw ValidationException::withMessages(['category' => 'La categoría tiene inscripciones activas.']);
        }

        $category->delete();
    }

    public function changeStatus(User $actor, Tournament $tournament, TournamentStatus $status): void
    {
        Gate::forUser($actor)->authorize('manageTournaments', $tournament->club);
        $tournament->refresh(); // se decide sobre el estado real, no sobre una copia en memoria

        if (! in_array($status, $tournament->status->next(), true)) {
            throw ValidationException::withMessages(['status' => "No se puede pasar de «{$tournament->status->label()}» a «{$status->label()}»."]);
        }

        if ($status === TournamentStatus::RegistrationOpen) {
            if (! $tournament->categories()->exists()) {
                throw ValidationException::withMessages(['status' => 'Agregá al menos una categoría antes de abrir la inscripción.']);
            }
            if ($tournament->registration_deadline->isPast()) {
                throw ValidationException::withMessages(['status' => 'El cierre de inscripción ya pasó: actualizalo antes de abrirla.']);
            }
        }

        if ($status === TournamentStatus::Finished
            && $tournament->matches()->where('is_bye', false)->whereNotIn('status', ['played', 'walkover'])->exists()) {
            throw ValidationException::withMessages(['status' => 'Quedan partidos sin resultado.']);
        }

        DB::transaction(function () use ($actor, $tournament, $status) {
            $old = $tournament->status;
            $tournament->status = $status;
            if ($old === TournamentStatus::Draft) {
                $tournament->published_at = now();
            }
            $tournament->save();

            if ($status === TournamentStatus::Cancelled) {
                // Libera las canchas reservadas para partidos.
                $tournament->matches()->whereNotNull('reservation_id')->get()
                    ->each(fn ($match) => app(MatchCourtBooking::class)->release($actor, $match, 'Torneo cancelado'));
            }

            Audit::record('tournament.status_changed', $tournament, ['status' => $old->value], ['status' => $status->value], $tournament->club_id);
        });
    }
}
