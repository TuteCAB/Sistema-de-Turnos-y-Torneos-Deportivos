<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve imágenes públicas guardadas en storage/app/public sin depender de
 * `storage:link` (el hosting no tiene SSH y puede no permitir enlaces simbólicos).
 * Solo expone la carpeta clubs/ y solo extensiones de imagen.
 */
class MediaController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        abort_unless(
            preg_match('#^clubs/\d+/(facilities/\d+/)?[A-Za-z0-9]{32}\.(jpg|png|webp)$#', $path) === 1,
            404
        );

        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=2592000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
