<?php

namespace App\Livewire\ClubPanel;

use App\Actions\Clubs\ManageClubMembers;
use App\Enums\ClubRole;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Members extends Component
{
    use InteractsWithClub;

    #[Locked]
    public Club $club;

    public string $email = '';

    public string $role = 'club_staff';

    public function mount(Club $club): void
    {
        $this->club = $club;
        $this->authorize('manageMembers', $this->club);
    }

    public function add(ManageClubMembers $action): void
    {
        $this->resetErrorBag();

        $this->validate([
            'email' => ['required', 'email'],
            'role' => ['required', Rule::enum(ClubRole::class)],
        ], [], ['email' => 'email', 'role' => 'rol']);

        $action->add(Auth::user(), $this->club, $this->email, ClubRole::from($this->role));

        $this->reset('email');
        $this->dispatch('notify', message: 'Miembro agregado.');
    }

    public function changeRole(int $userId, string $role, ManageClubMembers $action): void
    {
        $this->resetErrorBag();

        $action->changeRole(Auth::user(), $this->club, User::findOrFail($userId), ClubRole::tryFrom($role) ?? abort(422));
        $this->dispatch('notify', message: 'Rol actualizado.');
    }

    public function remove(int $userId, ManageClubMembers $action): void
    {
        $this->resetErrorBag();

        $action->remove(Auth::user(), $this->club, User::findOrFail($userId));
        $this->dispatch('notify', message: 'Miembro quitado del club.');
    }

    public function render()
    {
        $members = $this->club->members()->with('user')->where('status', 'active')->orderBy('joined_at')->get()
            ->map(function (ClubMember $m) {
                $m->setAttribute('role', $this->club->roleOf($m->user));

                return $m;
            });

        return view('livewire.club-panel.members', [
            'members' => $members,
            'roles' => ClubRole::cases(),
        ])->title('Miembros · '.$this->club->name);
    }
}
