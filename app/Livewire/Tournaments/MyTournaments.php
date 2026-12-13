<?php

namespace App\Livewire\Tournaments;

use App\Actions\Tournaments\ManageRegistrations;
use App\Models\TeamMember;
use App\Models\TournamentRegistration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Mis torneos')]
class MyTournaments extends Component
{
    public function respond(int $invitationId, bool $accept, ManageRegistrations $action): void
    {
        $this->resetErrorBag();
        $invitation = TeamMember::where('user_id', Auth::id())->findOrFail($invitationId);

        try {
            $action->respond(Auth::user(), $invitation, $accept);
        } catch (ValidationException $e) {
            $this->addError('invitations', $e->validator->errors()->first());

            return;
        }

        $this->dispatch('notify', message: $accept ? 'Aceptaste la invitación.' : 'Rechazaste la invitación.');
    }

    public function cancel(int $registrationId, ManageRegistrations $action): void
    {
        $this->resetErrorBag();
        $registration = $this->mine()->findOrFail($registrationId);

        try {
            $action->cancel(Auth::user(), $registration);
        } catch (ValidationException $e) {
            $this->addError('registrations', $e->validator->errors()->first());

            return;
        }

        $this->dispatch('notify', message: 'Inscripción cancelada.');
    }

    private function mine()
    {
        // Agrupado: así findOrFail() suma "AND id = ?" a toda la condición.
        return TournamentRegistration::where(fn ($q) => $q
            ->whereHas('players', fn ($p) => $p->where('user_id', Auth::id()))
            ->orWhereHas('team.members', fn ($m) => $m->where('user_id', Auth::id())));
    }

    public function render()
    {
        $invitations = TeamMember::where('user_id', Auth::id())->where('status', 'pending')
            ->with(['team.captain', 'team.members.user'])->get()
            ->map(function (TeamMember $m) {
                $m->setRelation('registration', TournamentRegistration::where('team_id', $m->team_id)->with(['tournament.club', 'category'])->first());

                return $m;
            })->filter(fn ($m) => $m->registration && $m->registration->status->value === 'incomplete');

        return view('livewire.tournaments.my-tournaments', [
            'invitations' => $invitations,
            'registrations' => $this->mine()->with(['tournament.club', 'tournament.sport', 'category', 'team.members.user'])->latest()->get(),
        ]);
    }
}
