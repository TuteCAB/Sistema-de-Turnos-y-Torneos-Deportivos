<?php

namespace App\Livewire\Booking;

use App\Actions\Reservations\BookReservation;
use App\Domain\Booking\AvailabilityService;
use App\Enums\FacilityStatus;
use App\Enums\ReservationStatus;
use App\Models\Club;
use App\Models\Facility;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Calendario público de disponibilidad: club → disciplina → instalación → fecha →
 * horario → confirmar. Se actualiza solo cada 15 s (no hay websockets en el hosting).
 */
#[Layout('layouts.app')]
class BookingCalendar extends Component
{
    #[Locked]
    public Club $club;

    #[Url(as: 'cancha')]
    public string $facilitySlug = '';

    #[Url(as: 'deporte')]
    public string $sportSlug = '';

    #[Url(as: 'fecha')]
    public string $date = '';

    /** Reserva en bloqueo temporal del usuario (se verifica la titularidad en cada uso). */
    public ?int $holdId = null;

    public string $notes = '';

    public function mount(Club $club): void
    {
        abort_unless($club->isActive(), 404);
        $this->club = $club;

        $facilities = $this->facilities();
        if (! $facilities->firstWhere('slug', $this->facilitySlug)) {
            $this->facilitySlug = $facilities->first()?->slug ?? '';
        }
        $this->normalizeSport();

        $dates = $this->dates();
        if (! in_array($this->date, $dates, true)) {
            $this->date = $dates[0];
        }

        // Si recargó la página con un turno guardado en este club, se recupera.
        if (Auth::check()) {
            $existing = Reservation::withoutGlobalScopes()->where('user_id', Auth::id())->where('club_id', $club->id)
                ->where('status', ReservationStatus::Pending)->whereNull('submitted_at')
                ->where('hold_expires_at', '>', now())->with('facility', 'sport')->first();
            if ($existing) {
                $this->holdId = $existing->id;
                $this->facilitySlug = $existing->facility->slug;
                $this->sportSlug = $existing->sport->slug;
                $this->date = $existing->starts_at->toDateString();
            }
        }

        // Si volvió del login con un turno elegido, se retoma.
        if (Auth::check() && ($pending = session()->pull('booking.pending_slot'))) {
            if (($pending['club'] ?? null) === $club->id) {
                try {
                    $this->hold($pending['start']);
                } catch (ValidationException $e) {
                    $this->addError('slot', $e->validator->errors()->first());
                }
            }
        }
    }

    /** @return Collection<int, Facility> */
    private function facilities()
    {
        return $this->club->facilities()->where('status', FacilityStatus::Active)
            ->whereHas('schedules')->with('sports')->orderBy('sort_order')->orderBy('name')->get();
    }

    private function facility(): ?Facility
    {
        return $this->facilities()->firstWhere('slug', $this->facilitySlug);
    }

    private function normalizeSport(): void
    {
        $sports = $this->facility()?->sports ?? collect();
        if (! $sports->firstWhere('slug', $this->sportSlug)) {
            $this->sportSlug = $sports->first()?->slug ?? '';
        }
    }

    /** @return array<int, string> */
    private function dates(): array
    {
        $days = (int) $this->club->bookingSettings()['max_advance_days'];
        $today = CarbonImmutable::today();

        return collect(range(0, $days))->map(fn ($i) => $today->addDays($i)->toDateString())->all();
    }

    public function updatedFacilitySlug(): void
    {
        $this->normalizeSport();
    }

    public function hold(string $start): void
    {
        $this->resetErrorBag();

        if (! Auth::check()) {
            session()->put('booking.pending_slot', ['club' => $this->club->id, 'start' => $start]);
            session()->put('url.intended', route('clubs.book', [
                'club' => $this->club, 'cancha' => $this->facilitySlug, 'deporte' => $this->sportSlug, 'fecha' => $this->date,
            ]));
            $this->redirectRoute('login');

            return;
        }

        if (! Auth::user()->hasVerifiedEmail()) {
            $this->redirectRoute('verification.notice');

            return;
        }

        $facility = $this->facility() ?? abort(404);
        $sport = $facility->sports->firstWhere('slug', $this->sportSlug) ?? abort(404);

        try {
            $startAt = CarbonImmutable::createFromFormat('Y-m-d H:i', $start);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['slot' => 'Horario inválido.']);
        }

        $reservation = app(BookReservation::class)->hold(Auth::user(), $facility->id, $sport->id, $startAt);
        $this->holdId = $reservation->id;
        $this->notes = '';
    }

    public function confirm(BookReservation $action): void
    {
        $this->resetErrorBag();
        $hold = $this->currentHold() ?? throw ValidationException::withMessages(['slot' => 'Se venció el tiempo para confirmar. Elegí el horario de nuevo.']);

        $this->validate(['notes' => ['nullable', 'string', 'max:500']], [], ['notes' => 'comentario']);

        try {
            $reservation = $action->confirm(Auth::user(), $hold, $this->notes);
        } catch (ValidationException $e) {
            $this->holdId = null;
            throw $e;
        }

        session()->flash('status', $reservation->isAwaitingClub()
            ? "Reserva {$reservation->code} enviada. El club tiene que aprobarla."
            : "¡Listo! Reserva {$reservation->code} confirmada.");
        $this->redirectRoute('reservations.mine');
    }

    public function cancelHold(BookReservation $action): void
    {
        if ($hold = $this->currentHold()) {
            $action->abandon(Auth::user(), $hold);
        }
        $this->holdId = null;
    }

    private function currentHold(): ?Reservation
    {
        if (! $this->holdId || ! Auth::check()) {
            return null;
        }

        $hold = Reservation::withoutGlobalScopes()->whereKey($this->holdId)->where('user_id', Auth::id())->first();

        return $hold?->holdIsValid() ? $hold : null;
    }

    public function render(AvailabilityService $availability)
    {
        $facility = $this->facility();
        $hold = $this->currentHold();
        if ($this->holdId && ! $hold) {
            $this->holdId = null;
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $this->date)->startOfDay();

        return view('livewire.booking.booking-calendar', [
            'facilities' => $this->facilities(),
            'facility' => $facility,
            'dates' => $this->dates(),
            'timeSlots' => $facility ? $availability->slotsFor($facility, $date) : collect(),
            'hold' => $hold?->load(['facility', 'sport']),
            'policy' => $this->club->cancellationPolicy(),
            'autoConfirm' => (bool) $this->club->bookingSettings()['auto_confirm'],
        ])->title('Reservar · '.$this->club->name);
    }
}
