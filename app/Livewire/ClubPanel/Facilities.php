<?php

namespace App\Livewire\ClubPanel;

use App\Actions\Facilities\SaveFacility;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Facilities extends Component
{
    use InteractsWithClub;

    #[Locked]
    public Club $club;

    public function mount(Club $club): void
    {
        $this->club = $club;
    }

    public function delete(int $facilityId, SaveFacility $action): void
    {
        $this->resetErrorBag();

        // Siempre a través del club: un id de otro club da 404.
        $facility = $this->club->facilities()->findOrFail($facilityId);
        $action->delete(Auth::user(), $this->club, $facility);

        $this->dispatch('notify', message: "Se eliminó «{$facility->name}».");
    }

    public function render()
    {
        return view('livewire.club-panel.facilities', [
            'facilities' => $this->club->facilities()->with(['sports', 'schedules', 'images'])->orderBy('sort_order')->orderBy('name')->get(),
            'canManage' => Auth::user()->can('manageFacilities', $this->club),
        ])->title('Instalaciones · '.$this->club->name);
    }
}
