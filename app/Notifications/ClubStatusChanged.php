<?php

namespace App\Notifications;

use App\Enums\ClubStatus;
use App\Models\Club;

/** A los administradores del club: la plataforma aprobó, suspendió o reactivó el club. */
class ClubStatusChanged extends SportNotification
{
    public function __construct(public Club $club, public ?string $reason = null)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'club';
    }

    public function title(): string
    {
        return match ($this->club->status) {
            ClubStatus::Active => "¡{$this->club->name} ya está publicado!",
            ClubStatus::Suspended => "{$this->club->name} fue suspendido",
            default => "Cambió el estado de {$this->club->name}",
        };
    }

    public function body(): string
    {
        $reason = $this->reason ? " Motivo: {$this->reason}" : '';

        return match ($this->club->status) {
            ClubStatus::Active => 'La administración de SportPlanning aprobó tu club: ya aparece en el buscador y recibe reservas online.',
            ClubStatus::Suspended => 'El club no aparece en el buscador y su panel no está disponible por ahora. Escribinos si creés que es un error.'.$reason,
            default => 'Estado actual: '.$this->club->status->label().'.'.$reason,
        };
    }

    public function url(): string
    {
        return $this->club->isActive() ? route('club.overview', $this->club) : route('dashboard');
    }
}
