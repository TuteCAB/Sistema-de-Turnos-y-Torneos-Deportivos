<?php

namespace App\Notifications;

use App\Enums\ClubRole;
use App\Models\Club;

/** A la persona sumada al equipo de un club. */
class AddedToClub extends SportNotification
{
    public function __construct(public Club $club, public ClubRole $role)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'club';
    }

    public function title(): string
    {
        return "Te sumaron al equipo de {$this->club->name}";
    }

    public function body(): string
    {
        return "Tu rol es: {$this->role->label()}. Ya podés entrar al panel del club.";
    }

    public function url(): string
    {
        return route('club.overview', $this->club);
    }
}
