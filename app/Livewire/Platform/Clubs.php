<?php

namespace App\Livewire\Platform;

use App\Actions\Clubs\ChangeClubStatus;
use App\Enums\ClubStatus;
use App\Models\Club;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Clubes')]
class Clubs extends Component
{
    use WithPagination;

    #[Url]
    public string $status = 'pending';

    #[Url(as: 'q')]
    public string $search = '';

    public function updating(string $name): void
    {
        if (in_array($name, ['status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function setStatus(int $clubId, string $status, ChangeClubStatus $action): void
    {
        $club = Club::findOrFail($clubId);
        $action->handle(Auth::user(), $club, ClubStatus::tryFrom($status) ?? abort(422));

        $this->dispatch('notify', message: "«{$club->name}»: {$club->status->label()}.");
    }

    public function render()
    {
        $term = trim($this->search);

        return view('livewire.platform.clubs', [
            'clubs' => Club::with(['creator', 'sports'])->withCount('facilities')
                ->when(ClubStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s))
                ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('city', 'like', "%{$term}%")))
                ->latest()->paginate(15),
            'counts' => Club::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }
}
