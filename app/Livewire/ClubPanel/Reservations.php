<?php

namespace App\Livewire\ClubPanel;

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\ManageClubReservations;
use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\Slot;
use App\Enums\ReservationStatus;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use App\Models\FacilityBlock;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class Reservations extends Component
{
    use InteractsWithClub;

    #[Locked]
    public Club $club;

    #[Url(as: 'fecha')]
    public string $date = '';

    #[Url(as: 'cancha')]
    public string $facilityFilter = '';

    #[Url(as: 'estado')]
    public string $statusFilter = 'active';

    #[Url(as: 'q')]
    public string $search = '';

    /** @var array<string, string|null> */
    public array $manual = [];

    /** @var array<string, string|null> */
    public array $blockForm = [];

    public ?int $cancelling = null;

    public string $cancelReason = '';

    public function mount(Club $club): void
    {
        $this->club = $club;
        $this->authorize('manageReservations', $club);

        if (! $this->validDate($this->date)) {
            $this->date = now()->toDateString();
        }

        $this->resetManual();
        $this->blockForm = ['facility_id' => '', 'starts_at' => $this->date.'T08:00', 'ends_at' => $this->date.'T12:00', 'reason' => ''];
    }

    private function validDate(string $value): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false;
    }

    private function resetManual(): void
    {
        $first = $this->club->facilities()->orderBy('sort_order')->orderBy('name')->first();
        $this->manual = [
            'facility_id' => (string) ($first?->id ?? ''),
            'sport_id' => (string) ($first?->sports()->first()?->id ?? ''),
            'start' => '',
            'customer_email' => '',
            'customer_name' => '',
            'customer_phone' => '',
            'notes' => '',
        ];
    }

    public function updatedManualFacilityId(): void
    {
        $facility = $this->club->facilities()->find($this->manual['facility_id']);
        $this->manual['sport_id'] = (string) ($facility?->sports()->first()?->id ?? '');
        $this->manual['start'] = '';
    }

    public function shiftDate(int $days): void
    {
        $this->date = CarbonImmutable::parse($this->date)->addDays($days)->toDateString();
        $this->manual['start'] = '';
    }

    public function createManual(ManageClubReservations $action): void
    {
        $this->resetErrorBag();

        try {
            $reservation = $action->createManual(Auth::user(), $this->club, [
                'facility_id' => $this->manual['facility_id'] ?: null,
                'sport_id' => $this->manual['sport_id'] ?: null,
                'starts_at' => $this->manual['start'] ?: null,
                'customer_email' => $this->manual['customer_email'] ?: null,
                'customer_name' => $this->manual['customer_name'] ?: null,
                'customer_phone' => $this->manual['customer_phone'] ?: null,
                'notes' => $this->manual['notes'] ?: null,
            ]);
        } catch (ValidationException $e) {
            throw $this->prefixed($e, 'manual', ['starts_at' => 'start', 'slot' => 'start']);
        }

        $this->resetManual();
        $this->dispatch('notify', message: "Reserva {$reservation->code} registrada.");
    }

    public function approve(int $id, ManageClubReservations $action): void
    {
        $this->resetErrorBag();
        $action->approve(Auth::user(), $this->find($id));
        $this->dispatch('notify', message: 'Reserva confirmada.');
    }

    public function noShow(int $id, ManageClubReservations $action): void
    {
        $this->resetErrorBag();
        $action->markNoShow(Auth::user(), $this->find($id));
        $this->dispatch('notify', message: 'Marcada como ausente.');
    }

    public function startCancel(int $id): void
    {
        $this->resetErrorBag();
        $this->cancelling = $id;
        $this->cancelReason = '';
    }

    public function cancel(CancelReservation $action): void
    {
        $this->resetErrorBag();
        $reservation = $this->find((int) $this->cancelling);

        try {
            $action->byClub(Auth::user(), $reservation, $this->cancelReason);
        } catch (ValidationException $e) {
            throw $this->prefixed($e, '', ['reason' => 'cancelReason']);
        }

        $this->cancelling = null;
        $this->dispatch('notify', message: "Reserva {$reservation->code} cancelada.");
    }

    public function createBlock(ManageClubReservations $action): void
    {
        $this->resetErrorBag();

        try {
            $action->block(Auth::user(), $this->club, [
                'facility_id' => $this->blockForm['facility_id'] ?: null,
                'starts_at' => str_replace('T', ' ', (string) $this->blockForm['starts_at']),
                'ends_at' => str_replace('T', ' ', (string) $this->blockForm['ends_at']),
                'reason' => $this->blockForm['reason'],
            ]);
        } catch (ValidationException $e) {
            throw $this->prefixed($e, 'blockForm');
        }

        $this->blockForm['reason'] = '';
        $this->dispatch('notify', message: 'Horario bloqueado.');
    }

    public function removeBlock(int $id, ManageClubReservations $action): void
    {
        $block = FacilityBlock::withoutGlobalScopes()->where('club_id', $this->club->id)->findOrFail($id);
        $action->unblock(Auth::user(), $this->club, $block);
        $this->dispatch('notify', message: 'Bloqueo eliminado.');
    }

    private function find(int $id): Reservation
    {
        return Reservation::withoutGlobalScopes()->where('club_id', $this->club->id)->findOrFail($id);
    }

    /** @param  array<string, string>  $rename */
    private function prefixed(ValidationException $e, string $prefix, array $rename = []): ValidationException
    {
        return ValidationException::withMessages(collect($e->errors())->mapWithKeys(function ($messages, $key) use ($prefix, $rename) {
            $key = $rename[$key] ?? $key;

            return [($prefix !== '' ? "{$prefix}." : '').$key => $messages];
        })->all());
    }

    public function render(AvailabilityService $availability)
    {
        $day = CarbonImmutable::parse($this->date)->startOfDay();
        $facilities = $this->club->facilities()->with('sports')->orderBy('sort_order')->orderBy('name')->get();
        $term = trim($this->search);

        $reservations = Reservation::withoutGlobalScopes()->where('club_id', $this->club->id)
            ->with(['facility', 'sport', 'user'])
            ->whereNotNull('submitted_at') // los bloqueos temporales de jugadores no se listan
            ->when($term === '', fn ($q) => $q->where('starts_at', '>=', $day)->where('starts_at', '<', $day->addDay()))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('code', strtoupper($term))
                ->orWhere('customer_name', 'like', "%{$term}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%"))))
            ->when($this->facilityFilter !== '', fn ($q) => $q->where('facility_id', (int) $this->facilityFilter))
            ->when($this->statusFilter === 'active', fn ($q) => $q->whereIn('status', ReservationStatus::ACTIVE))
            ->when(ReservationStatus::tryFrom($this->statusFilter), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('starts_at')->limit(200)->get();

        $manualFacility = $facilities->firstWhere('id', (int) $this->manual['facility_id']);
        $manualSlots = $manualFacility
            ? $availability->slotsFor($manualFacility, $day, CarbonImmutable::now()->subMinutes((int) $this->club->bookingSettings()['min_notice_minutes']))
                ->filter(fn (Slot $s) => $s->isAvailable())
            : collect();

        return view('livewire.club-panel.reservations', [
            'day' => $day,
            'facilities' => $facilities,
            'reservations' => $reservations,
            'manualFacility' => $manualFacility,
            'manualSlots' => $manualSlots,
            'blocks' => FacilityBlock::withoutGlobalScopes()->where('club_id', $this->club->id)
                ->where('ends_at', '>', now())->with('facility')->orderBy('starts_at')->get(),
            'stats' => [
                'today' => Reservation::withoutGlobalScopes()->where('club_id', $this->club->id)->whereIn('status', ReservationStatus::ACTIVE)
                    ->whereNotNull('submitted_at')->whereDate('starts_at', $day)->count(),
                'awaiting' => Reservation::withoutGlobalScopes()->where('club_id', $this->club->id)->where('status', ReservationStatus::Pending)
                    ->whereNotNull('submitted_at')->where('starts_at', '>', now())->count(),
            ],
        ])->title('Reservas · '.$this->club->name);
    }
}
