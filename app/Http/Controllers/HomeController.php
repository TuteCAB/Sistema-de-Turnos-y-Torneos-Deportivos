<?php

namespace App\Http\Controllers;

use App\Enums\TournamentStatus;
use App\Models\Sport;
use App\Models\Tournament;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('home', [
            'sports' => Sport::active()->get(['id', 'name', 'slug', 'icon', 'default_team_size']),
            'featuredTournaments' => Tournament::public()->with(['club', 'sport'])
                ->whereIn('status', [TournamentStatus::RegistrationOpen, TournamentStatus::Upcoming, TournamentStatus::InProgress])
                ->orderByRaw("FIELD(status, 'registration_open', 'in_progress', 'upcoming')")->orderBy('starts_on')
                ->limit(3)->get(),
        ]);
    }
}
