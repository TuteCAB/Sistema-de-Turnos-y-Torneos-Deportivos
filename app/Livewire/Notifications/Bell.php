<?php

namespace App\Livewire\Notifications;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Campanita del encabezado: cantidad de avisos sin leer y los últimos 5 (polling cada 30 s). */
class Bell extends Component
{
    public function open(string $id): void
    {
        $notification = Auth::user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $this->redirect($this->safeUrl($notification->data['url'] ?? null), navigate: false);
    }

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    /** Solo se redirige a direcciones del propio sitio. */
    private function safeUrl(?string $url): string
    {
        return is_string($url) && str_starts_with($url, url('/')) ? $url : route('notifications');
    }

    public function render()
    {
        $user = Auth::user();

        return view('livewire.notifications.bell', [
            'unread' => $user->unreadNotifications()->count(),
            'latest' => $user->notifications()->latest()->limit(5)->get(),
        ]);
    }
}
