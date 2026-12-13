<?php

namespace App\Livewire\Tournaments;

use App\Actions\Tournaments\ManageRegistrations;
use App\Enums\ParticipantType;
use App\Models\Tournament;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class RegisterForm extends Component
{
    #[Locked]
    public int $tournamentId;

    #[Url(as: 'categoria')]
    public ?int $categoryId = null;

    /** @var array<int, string> */
    public array $partners = [];

    public string $teamName = '';

    public function mount(Tournament $tournament): void
    {
        abort_unless($tournament->status->isPublic() && $tournament->club->isActive(), 404);

        $this->tournamentId = $tournament->id;
        if (! $tournament->categories()->whereKey($this->categoryId)->exists()) {
            $this->categoryId = $tournament->categories()->value('id');
        }
        $this->partners = array_fill(0, max(0, $tournament->team_size - 1), '');
    }

    private function tournament(): Tournament
    {
        return Tournament::withoutGlobalScopes()->with(['club', 'sport', 'categories'])->findOrFail($this->tournamentId);
    }

    public function register(ManageRegistrations $action): void
    {
        $this->resetErrorBag();
        $category = $this->tournament()->categories()->findOrFail($this->categoryId);

        $action->register(Auth::user(), $category, $this->partners, $this->teamName ?: null);

        session()->flash('status', $this->tournament()->team_size > 1
            ? 'Inscripción enviada. Queda confirmada cuando tus compañeros acepten la invitación desde "Mis torneos".'
            : '¡Listo! Ya estás inscripto/a.');
        $this->redirectRoute('tournaments.mine');
    }

    public function render()
    {
        $tournament = $this->tournament();

        return view('livewire.tournaments.register-form', [
            'tournament' => $tournament,
            'isTeam' => $tournament->participant_type === ParticipantType::Team,
        ])->title('Inscripción · '.$tournament->name);
    }
}
