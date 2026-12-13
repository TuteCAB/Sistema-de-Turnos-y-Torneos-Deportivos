<?php

namespace App\Livewire\ClubPanel;

use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Tournaments extends Component
{
    use InteractsWithClub;

    #[Locked]
    public Club $club;

    public function mount(Club $club): void
    {
        $this->club = $club;
        $this->authorize('manageTournaments', $club);
    }

    public function render()
    {
        return view('livewire.club-panel.tournaments', [
            'tournaments' => $this->club->tournaments()->with(['sport', 'categories'])->withCount(['registrations' => fn ($q) => $q->whereIn('status', ['incomplete', 'confirmed'])])
                ->orderByDesc('starts_on')->get(),
        ])->title('Torneos · '.$this->club->name);
    }
}
