<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\TournamentController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

/*
| API REST v1 — https://sportplanning.com.ar/api/v1
| Documentación interactiva: /docs/api (OpenAPI generado por Scramble).
| Autenticación: Authorization: Bearer <token> (Laravel Sanctum).
| Las reglas de negocio, permisos y el aislamiento entre clubes son los mismos que en la web:
| los controladores solo llaman a las acciones de app/Actions.
*/
Route::prefix('v1')->name('api.v1.')->middleware('throttle:api')->group(function () {
    Route::get('/status', fn () => response()->json([
        'data' => ['service' => 'SportPlanning API', 'version' => 'v1', 'status' => 'ok'],
    ]))->name('status');

    // Públicas
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:api-tokens')->name('auth.register');
    Route::post('/auth/tokens', [AuthController::class, 'token'])->middleware('throttle:api-tokens')->name('auth.token');

    Route::get('/sports', [CatalogController::class, 'sports'])->name('sports.index');
    Route::get('/clubs', [CatalogController::class, 'clubs'])->name('clubs.index');
    Route::get('/clubs/{club}', [CatalogController::class, 'club'])->name('clubs.show');
    Route::get('/clubs/{club}/facilities', [CatalogController::class, 'facilities'])->name('clubs.facilities');
    Route::get('/facilities/{facility:id}/availability', [CatalogController::class, 'availability'])->name('facilities.availability');

    Route::get('/tournaments', [TournamentController::class, 'index'])->name('tournaments.index');
    Route::get('/tournaments/{tournament}', [TournamentController::class, 'show'])->name('tournaments.show');
    Route::get('/categories/{category:id}/matches', [TournamentController::class, 'matches'])->name('categories.matches');
    Route::get('/categories/{category:id}/standings', [TournamentController::class, 'standings'])->name('categories.standings');

    // Con token. EnsureUserIsActive va después de autenticar para que una cuenta suspendida no pueda usar tokens viejos.
    Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
        Route::delete('/auth/tokens/current', [AuthController::class, 'destroy'])->name('auth.logout');

        Route::get('/me', [MeController::class, 'show'])->name('me.show');
        Route::patch('/me', [MeController::class, 'update'])->name('me.update');
        Route::put('/me/notification-preferences', [MeController::class, 'updatePreferences'])->name('me.preferences');
        Route::get('/me/reservations', [MeController::class, 'reservations'])->name('me.reservations');
        Route::get('/me/registrations', [MeController::class, 'registrations'])->name('me.registrations');
        Route::get('/me/notifications', [MeController::class, 'notifications'])->name('me.notifications');
        Route::post('/me/notifications/read-all', [MeController::class, 'readAllNotifications'])->name('me.notifications.read-all');
        Route::post('/me/notifications/{id}/read', [MeController::class, 'readNotification'])->name('me.notifications.read');

        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::post('/reservations/{reservation}/confirm', [ReservationController::class, 'confirm'])->name('reservations.confirm');
        Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');

        Route::get('/clubs/{club}/stats', [CatalogController::class, 'stats'])->name('clubs.stats');
        Route::get('/clubs/{club}/reservations', [ReservationController::class, 'clubIndex'])->name('club-reservations.index');
        Route::post('/clubs/{club}/reservations', [ReservationController::class, 'clubStore'])->name('club-reservations.store');

        Route::post('/categories/{category:id}/registrations', [TournamentController::class, 'register'])->name('categories.register');
        Route::post('/registrations/{registration:id}/invitation', [TournamentController::class, 'respondInvitation'])->name('registrations.invitation');
        Route::delete('/registrations/{registration:id}', [TournamentController::class, 'cancelRegistration'])->name('registrations.cancel');
        Route::post('/matches/{match:id}/results', [TournamentController::class, 'recordResult'])->name('matches.results');
    });
});
