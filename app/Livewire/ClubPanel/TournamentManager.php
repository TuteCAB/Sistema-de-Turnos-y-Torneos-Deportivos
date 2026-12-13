<?php

namespace App\Livewire\ClubPanel;

use App\Actions\Tournaments\FixtureBuilder;
use App\Actions\Tournaments\ManageRegistrations;
use App\Actions\Tournaments\ManageTournament;
use App\Actions\Tournaments\RecordResult;
use App\Domain\Scoring\ScoringRegistry;
use App\Enums\TournamentStatus;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use App\Models\Tournament;
use App\Models\TournamentCategory;
use App\Models\TournamentMatch;
use App\Models\TournamentRegistration;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Gestión completa de un torneo: estado, categorías, inscripciones, fixture y resultados. */
#[Layout('layouts.app')]
class TournamentManager extends Component
{
    use InteractsWithClub;

    #[Locked]
    public Club $club;

    #[Locked]
    public int $tournamentId;

    #[Url(as: 'categoria')]
    public ?int $categoryId = null;

    #[Url(as: 'vista')]
    public string $tab = 'inscripciones';

    /** @var array<string, string> */
    public array $categoryForm = ['name' => '', 'max_participants' => '16', 'requirements' => ''];

    public ?int $editingCategoryId = null;

    public ?int $rejectingId = null;

    public string $rejectReason = '';

    public ?int $schedulingMatchId = null;

    /** @var array<string, string> */
    public array $scheduleForm = ['scheduled_at' => '', 'facility_id' => ''];

    public ?int $scoringMatchId = null;

    /** @var array<string, mixed> */
    public array $scoreForm = [];

    public function mount(Club $club, Tournament $tournament): void
    {
        $this->club = $club;
        if ($tournament->club_id !== $club->id) {
            throw (new ModelNotFoundException)->setModel(Tournament::class);
        }
        $this->authorize('manageTournaments', $club);

        $this->tournamentId = $tournament->id;
        if (! $tournament->categories()->whereKey($this->categoryId)->exists()) {
            $this->categoryId = $tournament->categories()->value('id');
        }
    }

    private function tournament(): Tournament
    {
        return $this->club->tournaments()->with('sport')->findOrFail($this->tournamentId);
    }

    private function category(?int $id = null): TournamentCategory
    {
        return $this->tournament()->categories()->findOrFail($id ?? $this->categoryId);
    }

    private function match(int $id): TournamentMatch
    {
        return TournamentMatch::where('tournament_id', $this->tournamentId)->findOrFail($id);
    }

    private function registration(int $id): TournamentRegistration
    {
        return TournamentRegistration::where('tournament_id', $this->tournamentId)->findOrFail($id);
    }

    /** Ejecuta una acción y muestra sus errores de validación bajo la clave indicada. */
    private function attempt(callable $fn, string $errorKey, ?string $success = null): bool
    {
        $this->resetErrorBag();

        try {
            $fn();
        } catch (ValidationException $e) {
            $this->addError($errorKey, collect($e->errors())->flatten()->first());

            return false;
        }

        if ($success) {
            $this->dispatch('notify', message: $success);
        }

        return true;
    }

    // --- Estado ----------------------------------------------------------

    public function changeStatus(string $status, ManageTournament $action): void
    {
        $target = TournamentStatus::tryFrom($status) ?? abort(422);
        $this->attempt(fn () => $action->changeStatus(Auth::user(), $this->tournament(), $target), 'status', "Estado: {$target->label()}.");
    }

    // --- Categorías ------------------------------------------------------

    public function editCategory(?int $id = null): void
    {
        $this->resetErrorBag();
        $category = $id ? $this->category($id) : null;
        $this->editingCategoryId = $id ?? 0;
        $this->categoryForm = [
            'name' => $category->name ?? '',
            'max_participants' => (string) ($category->max_participants ?? 16),
            'requirements' => $category->requirements ?? '',
        ];
    }

    public function saveCategory(ManageTournament $action): void
    {
        $this->resetErrorBag();
        $existing = $this->editingCategoryId ? $this->category($this->editingCategoryId) : null;

        try {
            $category = $action->saveCategory(Auth::user(), $this->tournament(), $this->categoryForm, $existing);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["categoryForm.{$k}" => $m])->all());
        }

        $this->editingCategoryId = null;
        $this->categoryId ??= $category->id;
        $this->dispatch('notify', message: 'Categoría guardada.');
    }

    public function deleteCategory(int $id, ManageTournament $action): void
    {
        if ($this->attempt(fn () => $action->deleteCategory(Auth::user(), $this->tournament(), $this->category($id)), 'category', 'Categoría eliminada.')) {
            if ($this->categoryId === $id) {
                $this->categoryId = $this->tournament()->categories()->value('id');
            }
        }
    }

    // --- Inscripciones ---------------------------------------------------

    public function setSeed(int $registrationId, string $seed, ManageRegistrations $action): void
    {
        $this->attempt(fn () => $action->setSeed(Auth::user(), $this->registration($registrationId), $seed === '' ? null : (int) $seed), 'registrations');
    }

    public function reject(ManageRegistrations $action): void
    {
        if ($this->attempt(fn () => $action->reject(Auth::user(), $this->registration((int) $this->rejectingId), $this->rejectReason), 'rejectReason', 'Inscripción rechazada.')) {
            $this->rejectingId = null;
            $this->rejectReason = '';
        }
    }

    // --- Fixture ---------------------------------------------------------

    public function generateFixture(FixtureBuilder $builder): void
    {
        $this->attempt(fn () => $builder->generate(Auth::user(), $this->category()), 'fixture', 'Fixture generado como borrador.');
        $this->tab = 'fixture';
    }

    public function discardFixture(FixtureBuilder $builder): void
    {
        $this->attempt(fn () => $builder->discardDraft(Auth::user(), $this->category()), 'fixture', 'Borrador eliminado.');
    }

    public function publishFixture(FixtureBuilder $builder): void
    {
        $this->attempt(fn () => $builder->publish(Auth::user(), $this->category()), 'fixture', 'Fixture publicado.');
    }

    public function generateKnockout(FixtureBuilder $builder): void
    {
        $this->attempt(fn () => $builder->generateKnockoutFromGroups(Auth::user(), $this->category()), 'fixture', 'Fase final generada.');
    }

    public function swap(int $matchId, string $slot, string $registrationId, FixtureBuilder $builder): void
    {
        $this->attempt(fn () => $builder->swapParticipant(Auth::user(), $this->match($matchId), $slot, (int) $registrationId), 'fixture', 'Cruce actualizado.');
    }

    public function editSchedule(int $matchId): void
    {
        $this->resetErrorBag();
        $match = $this->match($matchId);
        $this->schedulingMatchId = $matchId;
        $this->scoringMatchId = null;
        $this->scheduleForm = [
            'scheduled_at' => $match->scheduled_at?->format('Y-m-d\TH:i') ?? '',
            'facility_id' => (string) ($match->facility_id ?? ''),
        ];
    }

    public function saveSchedule(FixtureBuilder $builder): void
    {
        $ok = $this->attempt(fn () => $builder->schedule(
            Auth::user(), $this->match((int) $this->schedulingMatchId),
            $this->scheduleForm['scheduled_at'] ?: null,
            $this->scheduleForm['facility_id'] !== '' ? (int) $this->scheduleForm['facility_id'] : null,
        ), 'schedule', 'Partido programado.');

        if ($ok) {
            $this->schedulingMatchId = null;
        }
    }

    // --- Resultados ------------------------------------------------------

    public function editScore(int $matchId): void
    {
        $this->resetErrorBag();
        $match = $this->match($matchId)->load('currentResult');
        $rule = ScoringRegistry::for($this->tournament()->sport);
        $current = $match->currentResult?->score ?? [];

        $this->scoringMatchId = $matchId;
        $this->schedulingMatchId = null;
        $this->scoreForm = [
            'sets' => collect(range(0, $rule->maxSets() - 1))->map(fn ($i) => [
                (string) ($current['sets'][$i][0] ?? ''), (string) ($current['sets'][$i][1] ?? ''),
            ])->all(),
            'home' => (string) ($current['home'] ?? ''),
            'away' => (string) ($current['away'] ?? ''),
            'penalties_winner' => $current['penalties_winner'] ?? '',
            'walkover' => '',
            'reason' => '',
        ];
    }

    public function saveScore(RecordResult $action): void
    {
        $input = $this->scoreForm;
        if ($input['walkover'] === '') {
            unset($input['walkover']);
        }

        $ok = $this->attempt(fn () => $action->record(Auth::user(), $this->match((int) $this->scoringMatchId), $input, $input['reason'] ?: null), 'score', 'Resultado guardado.');

        if ($ok) {
            $this->scoringMatchId = null;
        }
    }

    public function render()
    {
        $tournament = $this->tournament()->load('categories');
        $category = $this->categoryId ? $tournament->categories->firstWhere('id', $this->categoryId) : null;

        return view('livewire.club-panel.tournament-manager', [
            'tournament' => $tournament,
            'category' => $category,
            'registrations' => $category?->registrations()->with(['team.members.user'])->orderByRaw('seed is null, seed')->orderBy('created_at')->get() ?? collect(),
            'stages' => $category ? FixtureBuilder::stagesWithMatches($category) : collect(),
            'facilities' => $this->club->facilities()->whereHas('sports', fn ($q) => $q->whereKey($tournament->sport_id))->orderBy('name')->get(),
            'rule' => ScoringRegistry::for($tournament->sport),
            'canRecord' => Auth::user()->can('manageResults', $this->club),
        ])->title($tournament->name.' · '.$this->club->name);
    }
}
