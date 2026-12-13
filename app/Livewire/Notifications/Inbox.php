<?php

namespace App\Livewire\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Avisos')]
class Inbox extends Component
{
    use WithPagination;

    #[Url(as: 'ver')]
    public string $filter = 'todos';

    /** @var array<string, bool> */
    public array $preferences = [];

    public function mount(): void
    {
        $user = Auth::user();
        foreach (array_keys(User::EMAIL_CATEGORIES) as $key) {
            $this->preferences[$key] = $user->wantsEmail($key);
        }
    }

    public function open(string $id): void
    {
        $n = Auth::user()->notifications()->findOrFail($id);
        $n->markAsRead();

        $url = $n->data['url'] ?? null;
        $this->redirect(is_string($url) && str_starts_with($url, url('/')) ? $url : route('notifications'));
    }

    public function toggleRead(string $id): void
    {
        $n = Auth::user()->notifications()->findOrFail($id);
        $n->read_at ? $n->markAsUnread() : $n->markAsRead();
    }

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function savePreferences(): void
    {
        $clean = [];
        foreach (array_keys(User::EMAIL_CATEGORIES) as $key) {
            $clean[$key] = (bool) ($this->preferences[$key] ?? true);
        }

        Auth::user()->forceFill(['notification_preferences' => $clean])->save();
        $this->dispatch('notify', message: 'Preferencias guardadas.');
    }

    public function updatingFilter(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = Auth::user()->notifications()->latest();
        if ($this->filter === 'sin-leer') {
            $query->whereNull('read_at');
        }

        return view('livewire.notifications.inbox', [
            'notifications' => $query->paginate(15),
            'categories' => User::EMAIL_CATEGORIES,
        ]);
    }
}
