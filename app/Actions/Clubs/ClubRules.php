<?php

namespace App\Actions\Clubs;

use Illuminate\Validation\Rule;

/** Reglas de validación de los datos de un club (alta y edición). */
trait ClubRules
{
    /** @return array<string, mixed> */
    protected function clubRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 +()\-]{6,30}$/'],
            'address' => ['required', 'string', 'max:190'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'sports' => ['required', 'array', 'min:1'],
            'sports.*' => ['integer', Rule::exists('sports', 'id')->where('is_active', true)],
        ];
    }

    /** @return array<string, string> */
    protected function clubAttributeNames(): array
    {
        return [
            'name' => 'nombre del club', 'description' => 'descripción', 'phone' => 'teléfono',
            'address' => 'dirección', 'city' => 'ciudad', 'province' => 'provincia',
            'latitude' => 'latitud', 'longitude' => 'longitud', 'sports' => 'disciplinas',
        ];
    }

    /** @return array<string, string> */
    protected function clubMessages(): array
    {
        return [
            'sports.required' => 'Elegí al menos una disciplina.',
            'sports.min' => 'Elegí al menos una disciplina.',
            'phone.regex' => 'El teléfono solo puede contener números, espacios y los signos + ( ) -.',
        ];
    }
}
