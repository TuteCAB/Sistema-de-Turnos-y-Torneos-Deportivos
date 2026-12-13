<?php

namespace App\Livewire\Clubs;

use App\Actions\Clubs\RequestClub;
use App\Models\Sport;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Registrar mi club')]
class RequestClubForm extends Component
{
    public string $name = '';

    public string $description = '';

    public string $email = '';

    public string $phone = '';

    public string $address = '';

    public string $city = '';

    public string $province = '';

    /** @var array<int, int|string> */
    public array $sports = [];

    public function save(RequestClub $action): void
    {
        $this->resetErrorBag();

        $club = $action->create(Auth::user(), [
            'name' => trim($this->name),
            'description' => trim($this->description) ?: null,
            'email' => trim($this->email) ?: null,
            'phone' => trim($this->phone) ?: null,
            'address' => trim($this->address),
            'city' => trim($this->city),
            'province' => trim($this->province),
            'sports' => array_map('intval', $this->sports),
        ]);

        session()->flash('status', 'Solicitud enviada. Mientras la revisamos podés ir cargando tus instalaciones.');
        $this->redirectRoute('club.overview', ['club' => $club]);
    }

    public function render()
    {
        return view('livewire.clubs.request-club-form', ['sportList' => Sport::active()->get()]);
    }
}
