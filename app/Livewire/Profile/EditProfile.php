<?php

namespace App\Livewire\Profile;

use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Actions\Profile\UpdateSportProfiles;
use App\Models\Sport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Mi perfil')]
class EditProfile extends Component
{
    /** @var array<string, string|null> */
    public array $profile = [];

    /** @var array<string, string> */
    public array $passwords = ['current_password' => '', 'password' => '', 'password_confirmation' => ''];

    /** @var array<int, array{selected: bool, attributes: array<string, string|null>}> */
    public array $sports = [];

    public string $logoutPassword = '';

    public function mount(): void
    {
        $user = Auth::user();

        $this->profile = $user->only(['first_name', 'last_name', 'email', 'phone', 'city', 'province']);

        $current = $user->sportProfiles()->get()->keyBy('sport_id');

        foreach (Sport::active()->get() as $sport) {
            $existing = $current->get($sport->id);
            $this->sports[$sport->id] = [
                'selected' => (bool) $existing,
                'attributes' => collect($sport->profileFields())
                    ->mapWithKeys(fn ($field) => [$field['key'] => $existing?->attributes[$field['key']] ?? ''])
                    ->all(),
            ];
        }
    }

    public function saveProfile(UpdateUserProfileInformation $action): void
    {
        $this->resetErrorBag();

        $user = Auth::user();
        $emailBefore = $user->email;

        $this->withPrefixedErrors('profile', fn () => $action->update($user, $this->profile));

        $user->refresh();
        $this->profile['email'] = $user->email;

        session()->flash('status', $user->email !== $emailBefore
            ? 'Datos guardados. Te enviamos un correo para verificar tu nuevo email.'
            : 'Datos personales guardados.');

        $this->redirectRoute('profile', navigate: false);
    }

    public function savePassword(UpdateUserPassword $action): void
    {
        $this->resetErrorBag();

        $this->withPrefixedErrors('passwords', fn () => $action->update(Auth::user(), $this->passwords));

        $this->passwords = ['current_password' => '', 'password' => '', 'password_confirmation' => ''];
        $this->dispatch('notify', message: 'Contraseña actualizada.');
    }

    public function saveSports(UpdateSportProfiles $action): void
    {
        $this->resetErrorBag();

        $this->withPrefixedErrors('sports', fn () => $action->update(Auth::user(), $this->sports));

        $this->dispatch('notify', message: 'Disciplinas guardadas.');
    }

    public function logoutOtherSessions(): void
    {
        $this->resetErrorBag();

        $this->validate(['logoutPassword' => ['required', 'string']], [], ['logoutPassword' => 'contraseña']);

        if (! Hash::check($this->logoutPassword, Auth::user()->password)) {
            throw ValidationException::withMessages(['logoutPassword' => 'La contraseña no es correcta.']);
        }

        DB::table('sessions')
            ->where('user_id', Auth::id())
            ->where('id', '!=', session()->getId())
            ->delete();

        $this->logoutPassword = '';
        $this->dispatch('notify', message: 'Se cerraron las demás sesiones.');
    }

    /**
     * Las acciones validan con claves "planas" (email, password...). Livewire
     * necesita las claves con el prefijo de la propiedad para mostrarlas junto al campo.
     */
    private function withPrefixedErrors(string $prefix, callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            $messages = collect($e->errors())
                ->mapWithKeys(fn ($messages, $key) => ["{$prefix}.{$key}" => $messages])
                ->all();

            throw ValidationException::withMessages($messages);
        }
    }

    public function render()
    {
        $sessions = DB::table('sessions')
            ->where('user_id', Auth::id())
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn ($session) => (object) [
                'is_current' => $session->id === session()->getId(),
                'ip_address' => $session->ip_address,
                'agent' => $this->describeAgent((string) $session->user_agent),
                'last_active' => Carbon::createFromTimestamp($session->last_activity)->timezone(config('app.timezone'))->diffForHumans(),
            ]);

        return view('livewire.profile.edit-profile', [
            'sportList' => Sport::active()->get(),
            'sessions' => $sessions,
        ]);
    }

    private function describeAgent(string $agent): string
    {
        $browser = match (true) {
            Str::contains($agent, 'Edg/') => 'Edge',
            Str::contains($agent, 'OPR/') => 'Opera',
            Str::contains($agent, 'Chrome/') => 'Chrome',
            Str::contains($agent, 'Firefox/') => 'Firefox',
            Str::contains($agent, 'Safari/') => 'Safari',
            default => 'Navegador desconocido',
        };

        $os = match (true) {
            Str::contains($agent, 'Windows') => 'Windows',
            Str::contains($agent, 'Android') => 'Android',
            Str::contains($agent, ['iPhone', 'iPad']) => 'iOS',
            Str::contains($agent, 'Mac OS') => 'macOS',
            Str::contains($agent, 'Linux') => 'Linux',
            default => 'sistema desconocido',
        };

        return "{$browser} en {$os}";
    }
}
