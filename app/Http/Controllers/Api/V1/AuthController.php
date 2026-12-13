<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * @tags Autenticación
 */
class AuthController extends Controller
{
    /**
     * Crear cuenta.
     *
     * Envía el correo de verificación. Hasta verificar el email no se pueden hacer reservas ni inscripciones.
     *
     * @unauthenticated
     */
    public function register(Request $request, CreateNewUser $creator): JsonResponse
    {
        $request->validate(['device_name' => ['required', 'string', 'max:100']]);

        $user = $creator->create($request->only(['first_name', 'last_name', 'email', 'password', 'password_confirmation']));
        event(new Registered($user));

        return response()->json([
            'token' => $user->createToken($request->string('device_name'))->plainTextToken,
            'user' => new UserResource($user),
        ], 201);
    }

    /**
     * Ingresar (obtener un token).
     *
     * Devuelve un token personal para usar como `Authorization: Bearer <token>`. Máximo 5 intentos por minuto.
     *
     * @unauthenticated
     */
    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = User::where('email', mb_strtolower(trim($data['email'])))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        if (! $user->isActive()) {
            throw ValidationException::withMessages(['email' => 'Tu cuenta está suspendida. Comunicate con la administración.']);
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return response()->json([
            'token' => $user->createToken($data['device_name'])->plainTextToken,
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Cerrar sesión (revocar el token actual).
     */
    public function destroy(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }
}
