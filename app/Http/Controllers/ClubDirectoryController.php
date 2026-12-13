<?php

namespace App\Http\Controllers;

use App\Enums\FacilityStatus;
use App\Models\Club;
use App\Models\FacilitySchedule;
use App\Models\Sport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Listado y ficha pública de clubes. Solo se muestran clubes aprobados. */
class ClubDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'ciudad' => ['nullable', 'string', 'max:100'],
            'deporte' => ['nullable', 'string', 'max:60'],
        ]);

        $q = trim($filters['q'] ?? '');
        $city = trim($filters['ciudad'] ?? '');
        $sport = isset($filters['deporte']) ? Sport::active()->where('slug', $filters['deporte'])->first() : null;

        $clubs = Club::active()
            ->with('sports')
            ->withCount(['facilities' => fn ($f) => $f->where('status', FacilityStatus::Active)])
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->when($city !== '', fn ($query) => $query->where('city', 'like', "%{$city}%"))
            ->when($sport, fn ($query) => $query->whereHas('sports', fn ($s) => $s->whereKey($sport->id)))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('clubs.index', [
            'clubs' => $clubs,
            'sports' => Sport::active()->get(),
            'cities' => Club::active()->distinct()->orderBy('city')->pluck('city'),
            'filters' => ['q' => $q, 'ciudad' => $city, 'deporte' => $sport?->slug],
        ]);
    }

    public function show(Request $request, Club $club): View
    {
        // Un club pendiente o suspendido solo lo ven sus miembros y la plataforma.
        if (! $club->isActive() && ! $request->user()?->can('view', $club)) {
            abort(404);
        }

        $facilities = $club->facilities()
            ->where('status', '!=', FacilityStatus::Inactive)
            ->with(['sports', 'images', 'schedules'])
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        return view('clubs.show', [
            'club' => $club->load('sports'),
            'facilities' => $facilities,
            'days' => FacilitySchedule::DAYS,
        ]);
    }
}
