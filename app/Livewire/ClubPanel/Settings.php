<?php

namespace App\Livewire\ClubPanel;

use App\Actions\Clubs\UpdateClubSettings;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use App\Models\Sport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Settings extends Component
{
    use InteractsWithClub;

    #[Locked]
    public Club $club;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Club $club): void
    {
        $this->club = $club;
        $this->authorize('update', $this->club);

        $this->form = $this->club->only(['name', 'description', 'email', 'phone', 'address', 'city', 'province']);
        $this->form['sports'] = $this->club->sports()->pluck('sports.id')->map(fn ($id) => (string) $id)->all();
        $this->form['booking'] = $this->club->bookingSettings();
        $this->form['cancellation'] = $this->club->cancellationPolicy();
    }

    public function save(UpdateClubSettings $action): void
    {
        $this->resetErrorBag();

        $input = $this->form;
        $input['sports'] = array_map('intval', $input['sports'] ?? []);
        foreach (['description', 'email', 'phone'] as $optional) {
            $input[$optional] = filled($input[$optional] ?? null) ? trim($input[$optional]) : null;
        }

        try {
            $action->update(Auth::user(), $this->club, $input);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ["form.{$k}" => $m])->all()
            );
        }

        $this->dispatch('notify', message: 'Configuración guardada.');
    }

    public function render()
    {
        return view('livewire.club-panel.settings', ['sportList' => Sport::active()->get()])
            ->title('Configuración · '.$this->club->name);
    }
}
