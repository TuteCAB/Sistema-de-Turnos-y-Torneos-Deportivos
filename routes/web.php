<?php

use App\Http\Controllers\ClubDirectoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TournamentDirectoryController;
use App\Http\Middleware\EnsureClubAccess;
use App\Livewire\Booking\BookingCalendar;
use App\Livewire\Booking\MyReservations;
use App\Livewire\ClubPanel\Facilities as ClubFacilities;
use App\Livewire\ClubPanel\FacilityEditor;
use App\Livewire\ClubPanel\Members as ClubMembers;
use App\Livewire\ClubPanel\Overview as ClubOverview;
use App\Livewire\ClubPanel\Reservations as ClubReservations;
use App\Livewire\ClubPanel\Settings as ClubSettings;
use App\Livewire\ClubPanel\Stats;
use App\Livewire\ClubPanel\TournamentEditor;
use App\Livewire\ClubPanel\TournamentManager;
use App\Livewire\ClubPanel\Tournaments as ClubTournaments;
use App\Livewire\Clubs\RequestClubForm;
use App\Livewire\Notifications\Inbox;
use App\Livewire\Platform\Clubs as PlatformClubs;
use App\Livewire\Platform\Dashboard as PlatformDashboard;
use App\Livewire\Platform\Users as PlatformUsers;
use App\Livewire\Profile\EditProfile;
use App\Livewire\Tournaments\MyTournaments;
use App\Livewire\Tournaments\RegisterForm;
use Illuminate\Support\Facades\Route;

// Público
Route::get('/', HomeController::class)->name('home');
Route::get('/media/{path}', MediaController::class)->where('path', '.*')->name('media');

// Usuario autenticado (login, registro, verificación y recuperación las registra Fortify).
Route::middleware('auth')->group(function () {
    // El perfil es accesible sin email verificado (para poder corregir el email).
    Route::get('/perfil', EditProfile::class)->name('profile');
    Route::get('/avisos', Inbox::class)->name('notifications');

    Route::middleware('verified')->group(function () {
        Route::get('/panel', DashboardController::class)->name('dashboard');
        Route::get('/clubes/registrar', RequestClubForm::class)->name('clubs.request');
        Route::get('/mis-reservas', MyReservations::class)->name('reservations.mine');
        Route::get('/mis-torneos', MyTournaments::class)->name('tournaments.mine');
        Route::get('/torneos/{tournament}/inscripcion', RegisterForm::class)->name('tournaments.register');
    });
});

Route::get('/torneos', [TournamentDirectoryController::class, 'index'])->name('tournaments.index');
Route::get('/torneos/{tournament}', [TournamentDirectoryController::class, 'show'])->name('tournaments.show');

Route::get('/clubes', [ClubDirectoryController::class, 'index'])->name('clubs.index');
Route::get('/clubes/{club}', [ClubDirectoryController::class, 'show'])->name('clubs.show');
// La disponibilidad es pública; tomar un turno exige cuenta verificada (se valida en el componente y en la acción).
Route::get('/clubes/{club}/reservar', BookingCalendar::class)->name('clubs.book');

// Panel del club: pertenencia verificada en el backend y contexto de tenant fijado.
Route::middleware(['auth', 'verified', EnsureClubAccess::class])
    ->prefix('club/{club}')->name('club.')->scopeBindings()->group(function () {
        Route::get('/', ClubOverview::class)->name('overview');
        Route::get('/configuracion', ClubSettings::class)->name('settings');
        Route::get('/instalaciones', ClubFacilities::class)->name('facilities');
        Route::get('/instalaciones/nueva', FacilityEditor::class)->name('facilities.create');
        Route::get('/instalaciones/{facility}/editar', FacilityEditor::class)->name('facilities.edit');
        Route::get('/miembros', ClubMembers::class)->name('members');
        Route::get('/reservas', ClubReservations::class)->name('reservations');
        Route::get('/estadisticas', Stats::class)->name('stats');
        Route::get('/reportes/{type}.csv', [ReportController::class, 'club'])->name('reports');
        Route::get('/torneos', ClubTournaments::class)->name('tournaments');
        Route::get('/torneos/nuevo', TournamentEditor::class)->name('tournaments.create');
        Route::get('/torneos/{tournament}/editar', TournamentEditor::class)->name('tournaments.edit');
        Route::get('/torneos/{tournament}', TournamentManager::class)->name('tournaments.manage');
    });

// Administración de la plataforma: control en el backend con Gate, no solo en la UI.
Route::middleware(['auth', 'verified', 'can:access-platform-admin'])
    ->prefix('admin')->name('platform.')->group(function () {
        Route::get('/', PlatformDashboard::class)->name('dashboard');
        Route::get('/usuarios', PlatformUsers::class)->name('users');
        Route::get('/clubes', PlatformClubs::class)->name('clubs');
        Route::get('/estadisticas', App\Livewire\Platform\Stats::class)->name('stats');
        Route::get('/reportes/clubes.csv', [ReportController::class, 'platform'])->name('reports');
    });
