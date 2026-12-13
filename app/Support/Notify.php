<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\SportNotification;
use Illuminate\Support\Facades\Notification;

/** Envía un aviso a uno o varios usuarios, sin repetidos, sin cuentas suspendidas y sin el autor de la acción. */
class Notify
{
    /** @param  iterable<User>|User|null  $users */
    public static function send(iterable|User|null $users, SportNotification $notification, ?User $except = null): void
    {
        $recipients = collect($users instanceof User ? [$users] : ($users ?? []))
            ->filter(fn ($u) => $u instanceof User && $u->isActive() && $u->id !== $except?->id)
            ->unique('id')
            ->values();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $notification);
        }
    }
}
