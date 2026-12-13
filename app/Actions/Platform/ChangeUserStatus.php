<?php

namespace App\Actions\Platform;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChangeUserStatus
{
    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, User $target, UserStatus $status): void
    {
        if (! Gate::forUser($actor)->allows('access-platform-admin')) {
            throw new AuthorizationException('No tenés permiso para administrar usuarios.');
        }

        if ($actor->is($target)) {
            throw new AuthorizationException('No podés cambiar el estado de tu propia cuenta.');
        }

        if ($target->isPlatformAdmin()) {
            throw new AuthorizationException('No se puede suspender a otro administrador de plataforma.');
        }

        if ($target->status === $status) {
            return;
        }

        DB::transaction(function () use ($target, $status) {
            $old = $target->status->value;
            $target->forceFill(['status' => $status])->save();

            if ($status === UserStatus::Suspended) {
                // Cierra todas sus sesiones y revoca sus tokens de API.
                DB::table('sessions')->where('user_id', $target->id)->delete();
                $target->tokens()->delete();
            }

            Audit::record('user.status_changed', $target, ['status' => $old], ['status' => $status->value]);
        });
    }
}
