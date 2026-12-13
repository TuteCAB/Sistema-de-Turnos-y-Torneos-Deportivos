<?php

namespace App\Livewire\Booking;

use App\Actions\Reservations\CancelReservation;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Mis reservas')]
class MyReservations extends Component
{
    use WithPagination;

    public ?int $cancelling = null;

    public string $reason = '';

    public function startCancel(int $id): void
    {
        $this->resetErrorBag();
        $this->cancelling = $id;
        $this->reason = '';
    }

    public function cancel(CancelReservation $action): void
    {
        $this->resetErrorBag();
        $reservation = $this->mine()->findOrFail($this->cancelling);

        $this->validate(['reason' => ['nullable', 'string', 'max:190']]);
        $action->byUser(Auth::user(), $reservation, $this->reason ?: null);

        $this->cancelling = null;
        $this->dispatch('notify', message: "Reserva {$reservation->code} cancelada.");
    }

    private function mine()
    {
        return Reservation::withoutGlobalScopes()->where('user_id', Auth::id());
    }

    public function render(CancelReservation $cancel)
    {
        $upcoming = $this->mine()->with(['club', 'facility', 'sport'])
            ->whereIn('status', ReservationStatus::ACTIVE)->whereNotNull('submitted_at')
            ->where('ends_at', '>', now())->orderBy('starts_at')->get()
            ->each(fn (Reservation $r) => $r->setAttribute('cancel_blocker', $cancel->userCancellationBlocker($r)));

        $history = $this->mine()->with(['club', 'facility', 'sport'])
            ->where(fn ($q) => $q->whereNotIn('status', ReservationStatus::ACTIVE)->orWhere('ends_at', '<=', now()))
            ->whereNotNull('submitted_at')
            ->orderByDesc('starts_at')->paginate(10);

        return view('livewire.booking.my-reservations', compact('upcoming', 'history'));
    }
}
