<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Models\Club;
use App\Models\Reservation;
use App\Models\TeamMember;
use App\Models\TournamentRegistration;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $profiles = $user->sportProfiles()->with('sport')->get();

        $clubs = $user->clubs()->orderBy('name')->get()
            ->map(fn (Club $club) => ['club' => $club, 'role' => $club->roleOf($user)]);

        $nextReservations = Reservation::withoutGlobalScopes()->where('user_id', $user->id)
            ->whereIn('status', ReservationStatus::ACTIVE)->whereNotNull('submitted_at')
            ->where('ends_at', '>', now())->with(['club', 'facility'])->orderBy('starts_at')->limit(3)->get();

        return view('panel.dashboard', [
            'user' => $user,
            'nextReservations' => $nextReservations,
            'pendingInvitations' => TeamMember::where('user_id', $user->id)->where('status', 'pending')
                ->whereHas('team', fn ($t) => $t->whereIn('id', TournamentRegistration::where('status', 'incomplete')->select('team_id')))
                ->count(),
            'profiles' => $profiles,
            'clubs' => $clubs,
            'completion' => collect([$user->phone, $user->city, $user->province, $profiles->isNotEmpty() ?: null])
                ->filter()->count(),
        ]);
    }
}
