<?php

namespace App\Actions\Facilities;

use App\Models\Facility;
use App\Models\FacilityImage;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Imágenes de instalaciones. Se valida tipo real (no la extensión), tamaño y
 * dimensiones; se guardan con nombre aleatorio y se sirven por una ruta controlada.
 */
class ManageFacilityImages
{
    public const MAX_IMAGES = 6;

    public function add(User $actor, Facility $facility, UploadedFile $file): FacilityImage
    {
        Gate::forUser($actor)->authorize('manageFacilities', $facility->club);

        if ($facility->images()->count() >= self::MAX_IMAGES) {
            throw ValidationException::withMessages(['photo' => 'Cada instalación puede tener hasta '.self::MAX_IMAGES.' imágenes.']);
        }

        Validator::make(['photo' => $file], [
            'photo' => ['required', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(3 * 1024)
                ->dimensions(Rule::dimensions()->minWidth(400)->minHeight(300)->maxWidth(6000)->maxHeight(6000))],
        ], [], ['photo' => 'imagen'])->validate();

        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $path = $file->storeAs("clubs/{$facility->club_id}/facilities/{$facility->id}", Str::random(32).'.'.$extension, 'public');

        $image = $facility->images()->create([
            'path' => $path,
            'sort_order' => (int) $facility->images()->max('sort_order') + 1,
        ]);

        Audit::record('facility.image_added', $facility, null, ['image_id' => $image->id], $facility->club_id);

        return $image;
    }

    public function remove(User $actor, Facility $facility, FacilityImage $image): void
    {
        Gate::forUser($actor)->authorize('manageFacilities', $facility->club);

        if ($image->facility_id !== $facility->id) {
            throw new LogicException('La imagen no pertenece a esta instalación.');
        }

        Storage::disk('public')->delete($image->path);
        $image->delete();

        Audit::record('facility.image_removed', $facility, ['image_id' => $image->id], null, $facility->club_id);
    }
}
