<?php

namespace App\Livewire\Platform;

use App\Enums\ClubStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Sport;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Administración de la plataforma')]
class Dashboard extends Component
{
    public function render()
    {
        return view('livewire.platform.dashboard', [
            'stats' => [
                'users' => User::count(),
                'verified' => User::whereNotNull('email_verified_at')->count(),
                'suspended' => User::where('status', UserStatus::Suspended)->count(),
                'new_7d' => User::where('created_at', '>=', now()->subDays(7))->count(),
                'sports' => Sport::where('is_active', true)->count(),
                'clubs_active' => Club::where('status', ClubStatus::Active)->count(),
                'clubs_pending' => Club::where('status', ClubStatus::Pending)->count(),
            ],
            'recentUsers' => User::latest()->limit(5)->get(),
            'recentActivity' => AuditLog::with('user')->latest('created_at')->limit(8)->get(),
        ]);
    }
}
