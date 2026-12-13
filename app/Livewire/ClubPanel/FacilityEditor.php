<?php

namespace App\Livewire\ClubPanel;

use App\Actions\Facilities\ManageFacilityImages;
use App\Actions\Facilities\SaveFacility;
use App\Actions\Facilities\SaveFacilitySchedules;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use App\Models\Facility;
use App\Models\FacilitySchedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class FacilityEditor extends Component
{
    use InteractsWithClub, WithFileUploads;

    #[Locked]
    public Club $club;

    #[Locked]
    public ?int $facilityId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, array<int, array{opens_at: string, closes_at: string, price: string}>> */
    public array $week = [];

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public function mount(Club $club, ?Facility $facility = null): void
    {
        $this->club = $club;
        $this->authorize('manageFacilities', $this->club);

        $facility = $facility?->exists ? $facility : null;

        if ($facility && $facility->club_id !== $club->id) {
            throw (new ModelNotFoundException)->setModel(Facility::class, [$facility->id]);
        }
        $this->facilityId = $facility?->id;

        $this->form = [
            'name' => $facility->name ?? '',
            'type' => $facility?->type->value ?? 'outdoor',
            'surface' => $facility->surface ?? '',
            'capacity' => $facility->capacity ?? '',
            'description' => $facility->description ?? '',
            'features' => $facility->features ?? [],
            'base_price' => $facility?->base_price ?? '',
            'slot_granularity_minutes' => (string) ($facility->slot_granularity_minutes ?? 30),
            'slot_duration_minutes' => (string) ($facility->slot_duration_minutes ?? 60),
            'status' => $facility?->status->value ?? 'active',
            'sports' => $facility ? $facility->sports()->pluck('sports.id')->map(fn ($id) => (string) $id)->all() : [],
        ];

        $this->week = array_fill_keys([1, 2, 3, 4, 5, 6, 0], []);
        foreach ($facility?->schedules ?? [] as $s) {
            $this->week[$s->day_of_week][] = [
                'opens_at' => $s->opensAt(),
                'closes_at' => $s->closesAt(),
                'price' => $s->price !== null ? (string) $s->price : '',
            ];
        }
    }

    private function facility(): ?Facility
    {
        // Siempre a través del club: un id ajeno no se encuentra.
        return $this->facilityId ? $this->club->facilities()->findOrFail($this->facilityId) : null;
    }

    public function save(SaveFacility $action): void
    {
        $this->resetErrorBag();

        $input = $this->form;
        $input['sports'] = array_map('intval', $input['sports'] ?? []);
        $input['capacity'] = $input['capacity'] === '' ? null : $input['capacity'];

        try {
            $facility = $action->save(Auth::user(), $this->club, $input, $this->facility());
        } catch (ValidationException $e) {
            throw $this->prefixed($e, 'form');
        }

        if (! $this->facilityId) {
            session()->flash('status', 'Instalación creada. Ahora cargá sus horarios.');
            $this->redirectRoute('club.facilities.edit', ['club' => $this->club, 'facility' => $facility]);

            return;
        }

        $this->dispatch('notify', message: 'Instalación guardada.');
    }

    public function addRange(int $day): void
    {
        $last = end($this->week[$day]) ?: null;
        $this->week[$day][] = ['opens_at' => $last['closes_at'] ?? '08:00', 'closes_at' => '23:00', 'price' => ''];
    }

    public function removeRange(int $day, int $index): void
    {
        unset($this->week[$day][$index]);
        $this->week[$day] = array_values($this->week[$day]);
    }

    /** Copia las franjas del lunes al resto de los días hábiles. */
    public function copyMondayToWeekdays(): void
    {
        foreach ([2, 3, 4, 5] as $day) {
            $this->week[$day] = $this->week[1];
        }
    }

    public function saveSchedules(SaveFacilitySchedules $action): void
    {
        $this->resetErrorBag();

        $facility = $this->facility() ?? abort(404);

        $action->save(Auth::user(), $facility, $this->week);
        $this->dispatch('notify', message: 'Horarios guardados.');
    }

    public function uploadPhoto(ManageFacilityImages $action): void
    {
        $this->resetErrorBag();

        $facility = $this->facility() ?? abort(404);

        if (! $this->photo) {
            throw ValidationException::withMessages(['photo' => 'Elegí una imagen.']);
        }

        $action->add(Auth::user(), $facility, $this->photo);
        $this->photo = null;
        $this->dispatch('notify', message: 'Imagen agregada.');
    }

    public function removePhoto(int $imageId, ManageFacilityImages $action): void
    {
        $facility = $this->facility() ?? abort(404);
        $action->remove(Auth::user(), $facility, $facility->images()->findOrFail($imageId));
        $this->dispatch('notify', message: 'Imagen eliminada.');
    }

    private function prefixed(ValidationException $e, string $prefix): ValidationException
    {
        return ValidationException::withMessages(
            collect($e->errors())->mapWithKeys(fn ($m, $k) => ["{$prefix}.{$k}" => $m])->all()
        );
    }

    public function render()
    {
        $facility = $this->facility();

        return view('livewire.club-panel.facility-editor', [
            'facility' => $facility,
            'images' => $facility?->images ?? collect(),
            'clubSports' => $this->club->sports()->orderBy('sort_order')->get(),
            'days' => FacilitySchedule::DAYS,
        ])->title(($facility ? 'Editar '.$facility->name : 'Nueva instalación').' · '.$this->club->name);
    }
}
