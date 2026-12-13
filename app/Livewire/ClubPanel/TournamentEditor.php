<?php

namespace App\Livewire\ClubPanel;

use App\Actions\Tournaments\ManageTournament;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use App\Models\Tournament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class TournamentEditor extends Component
{
    use InteractsWithClub;

    #[Locked]
    public Club $club;

    #[Locked]
    public ?int $tournamentId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Club $club, ?Tournament $tournament = null): void
    {
        $this->club = $club;
        $this->authorize('manageTournaments', $club);

        $tournament = $tournament?->exists ? $tournament : null;
        if ($tournament && $tournament->club_id !== $club->id) {
            throw (new ModelNotFoundException)->setModel(Tournament::class);
        }
        $this->tournamentId = $tournament?->id;

        $settings = array_merge(Tournament::DEFAULT_SETTINGS, $tournament->settings ?? []);
        $firstSport = $club->sports()->orderBy('sort_order')->first();

        $this->form = [
            'name' => $tournament->name ?? '',
            'sport_id' => (string) ($tournament->sport_id ?? $firstSport?->id ?? ''),
            'description' => $tournament->description ?? '',
            'rules' => $tournament->rules ?? '',
            'location' => $tournament->location ?? $club->address.', '.$club->city,
            'starts_on' => $tournament?->starts_on->toDateString() ?? now()->addWeeks(3)->toDateString(),
            'ends_on' => $tournament?->ends_on->toDateString() ?? now()->addWeeks(3)->addDays(2)->toDateString(),
            'registration_deadline' => $tournament?->registration_deadline->format('Y-m-d\TH:i') ?? now()->addWeeks(2)->setTime(23, 0)->format('Y-m-d\TH:i'),
            'registration_fee' => $tournament?->registration_fee ?? '',
            'participant_type' => $tournament?->participant_type->value ?? ($firstSport?->default_team_size === 2 ? 'pair' : 'individual'),
            'team_size' => (string) ($tournament->team_size ?? ($firstSport?->default_team_size === 2 ? 2 : 1)),
            'format' => $tournament?->format->value ?? 'groups_knockout',
            'settings' => [
                'points_win' => (string) $settings['points_win'],
                'points_draw' => (string) $settings['points_draw'],
                'points_loss' => (string) $settings['points_loss'],
                'groups_count' => (string) $settings['groups_count'],
                'qualifiers_per_group' => (string) $settings['qualifiers_per_group'],
                'tiebreakers' => $settings['tiebreakers'],
            ],
        ];
    }

    public function updatedFormParticipantType(string $value): void
    {
        $this->form['team_size'] = match ($value) {
            'individual' => '1',
            'pair' => '2',
            default => (int) $this->form['team_size'] > 2 ? $this->form['team_size'] : '5',
        };
    }

    public function moveTiebreaker(int $index, int $direction): void
    {
        $list = $this->form['settings']['tiebreakers'];
        $target = $index + $direction;
        if (isset($list[$index], $list[$target])) {
            [$list[$index], $list[$target]] = [$list[$target], $list[$index]];
            $this->form['settings']['tiebreakers'] = array_values($list);
        }
    }

    public function toggleTiebreaker(string $key): void
    {
        $list = $this->form['settings']['tiebreakers'];
        $this->form['settings']['tiebreakers'] = in_array($key, $list, true)
            ? array_values(array_diff($list, [$key]))
            : [...$list, $key];
    }

    public function save(ManageTournament $action): void
    {
        $this->resetErrorBag();
        $input = $this->form;
        $input['registration_deadline'] = str_replace('T', ' ', (string) $input['registration_deadline']);
        $input['registration_fee'] = $input['registration_fee'] === '' ? null : $input['registration_fee'];

        $existing = $this->tournamentId ? $this->club->tournaments()->findOrFail($this->tournamentId) : null;

        try {
            $tournament = $action->save(Auth::user(), $this->club, $input, $existing);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["form.{$k}" => $m])->all());
        }

        session()->flash('status', $existing ? 'Torneo actualizado.' : 'Torneo creado como borrador. Agregá las categorías.');
        $this->redirectRoute('club.tournaments.manage', ['club' => $this->club, 'tournament' => $tournament]);
    }

    public function render()
    {
        return view('livewire.club-panel.tournament-editor', [
            'sports' => $this->club->sports()->orderBy('sort_order')->get(),
            'hasRegistrations' => $this->tournamentId && $this->club->tournaments()->findOrFail($this->tournamentId)->registrations()->exists(),
        ])->title(($this->tournamentId ? 'Editar torneo' : 'Nuevo torneo').' · '.$this->club->name);
    }
}
