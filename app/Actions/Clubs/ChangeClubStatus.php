<?php

namespace App\Actions\Clubs;

use App\Enums\ClubRole;
use App\Enums\ClubStatus;
use App\Models\Club;
use App\Models\User;
use App\Notifications\ClubStatusChanged;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Aprobar, suspender o reactivar un club (solo administración de plataforma). */
class ChangeClubStatus
{
    public function handle(User $actor, Club $club, ClubStatus $status, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('changeStatus', $club);

        if ($club->status === $status) {
            return;
        }

        DB::transaction(function () use ($actor, $club, $status, $reason) {
            $old = $club->status->value;

            $club->status = $status;
            if ($status === ClubStatus::Active && ! $club->approved_at) {
                $club->approved_at = now();
                $club->approved_by = $actor->id;
            }
            $club->save();

            Audit::record('club.status_changed', $club, ['status' => $old], ['status' => $status->value, 'reason' => $reason], $club->id);

            // A los administradores del club (se consultan sin depender del estado del club).
            $admins = $club->members()->where('status', 'active')->with('user')->get()->pluck('user')->filter()
                ->filter(fn (User $u) => $club->roleOf($u) === ClubRole::Admin);
            Notify::send($admins, new ClubStatusChanged($club, $reason), except: $actor);
        });
    }
}
