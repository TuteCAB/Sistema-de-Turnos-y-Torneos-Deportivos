<?php

namespace App\Livewire\ClubPanel;

use App\Enums\FacilityStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Reservation;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Overview extends Component
{
    use InteractsWithClub;

    #[Locked]
    public Club $club;

    public function mount(Club $club): void
    {
        $this->club = $club;
    }

    public function render()
    {
        $facilities = $this->club->facilities()->withCount('schedules')->get();

        return view('livewire.club-panel.overview', [
            'facilityCount' => $facilities->count(),
            'availableCount' => $facilities->where('status', FacilityStatus::Active)->count(),
            'withoutSchedule' => $facilities->where('schedules_count', 0)->count(),
            'memberCount' => $this->club->members()->where('status', 'active')->count(),
            'todayReservations' => Reservation::withoutGlobalScopes()->where('club_id', $this->club->id)
                ->whereIn('status', ReservationStatus::ACTIVE)->whereNotNull('submitted_at')
                ->whereDate('starts_at', today())->count(),
            'sports' => $this->club->sports()->orderBy('sort_order')->get(),
            'myRole' => $this->club->roleOf(Auth::user()),
            'activity' => AuditLog::with('user')->where('club_id', $this->club->id)->latest('created_at')->limit(8)->get(),
        ])->title($this->club->name);
    }
}
