<?php

namespace App\Actions\Profile;

use App\Models\Sport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Guarda las disciplinas favoritas del usuario y sus datos opcionales
 * (nivel, posición, mano...). Los valores se validan contra el
 * profile_schema de cada disciplina, así nuevas disciplinas no requieren código.
 */
class UpdateSportProfiles
{
    /**
     * @param  array<int|string, array{selected?: bool, attributes?: array<string, string|null>}>  $input  indexado por sport_id
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        $sports = Sport::active()->get()->keyBy('id');

        $rules = [];
        $attributeNames = [];

        foreach ($input as $sportId => $data) {
            $sport = $sports->get((int) $sportId);

            if (! $sport) {
                throw ValidationException::withMessages(['sports' => 'Una de las disciplinas elegidas no existe.']);
            }

            foreach ($sport->profileFields() as $field) {
                $key = "{$sportId}.attributes.{$field['key']}";
                $rules[$key] = ['nullable', 'string', 'max:60'];

                if (($field['type'] ?? 'text') === 'select') {
                    $rules[$key][] = Rule::in($field['options'] ?? []);
                }

                $attributeNames[$key] = mb_strtolower($field['label']).' ('.$sport->name.')';
            }
        }

        Validator::make($input, $rules, [], $attributeNames)->validate();

        DB::transaction(function () use ($user, $input, $sports) {
            foreach ($input as $sportId => $data) {
                $sport = $sports->get((int) $sportId);
                $selected = (bool) ($data['selected'] ?? false);

                if (! $selected) {
                    $user->sportProfiles()->where('sport_id', $sport->id)->delete();

                    continue;
                }

                $allowedKeys = collect($sport->profileFields())->pluck('key')->all();
                $attributes = collect($data['attributes'] ?? [])
                    ->only($allowedKeys)
                    ->filter(fn ($value) => filled($value))
                    ->all();

                $user->sportProfiles()->updateOrCreate(
                    ['sport_id' => $sport->id],
                    ['is_favorite' => true, 'attributes' => $attributes ?: null],
                );
            }
        });
    }
}
