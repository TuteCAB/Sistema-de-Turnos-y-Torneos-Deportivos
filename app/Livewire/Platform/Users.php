<?php

namespace App\Livewire\Platform;

use App\Actions\Platform\ChangeUserStatus;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Usuarios')]
class Users extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function updating(string $name): void
    {
        if (in_array($name, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function setStatus(int $userId, string $status, ChangeUserStatus $action): void
    {
        $target = User::findOrFail($userId);

        try {
            $action->handle(Auth::user(), $target, UserStatus::tryFrom($status) ?? abort(422));
        } catch (AuthorizationException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');

            return;
        }

        $this->dispatch('notify', message: $status === 'suspended'
            ? "{$target->name} fue suspendido y se cerraron sus sesiones."
            : "{$target->name} fue reactivado.");
    }

    public function render()
    {
        $term = trim($this->search);

        $users = User::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('email', 'like', "%{$term}%")
                ->orWhere('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%")))
            ->when(in_array($this->status, ['active', 'suspended'], true), fn ($q) => $q->where('status', $this->status))
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('livewire.platform.users', ['users' => $users]);
    }
}
