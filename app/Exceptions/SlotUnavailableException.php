<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * El horario ya fue tomado por otra reserva. En la web se muestra como un error de
 * validación común; en la API se responde 409 Conflict con code = slot_unavailable.
 */
class SlotUnavailableException extends ValidationException
{
    public static function make(): static
    {
        return static::withMessages(['slot' => 'El horario ya no está disponible.']);
    }
}
