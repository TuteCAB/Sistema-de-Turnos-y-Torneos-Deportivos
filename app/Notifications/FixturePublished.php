<?php

namespace App\Notifications;

use App\Models\TournamentCategory;

/** A los participantes: se publicó el fixture de su categoría. */
class FixturePublished extends SportNotification
{
    public function __construct(public TournamentCategory $category)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'tournaments';
    }

    public function title(): string
    {
        return 'Se publicó el fixture · '.$this->category->tournament->name;
    }

    public function body(): string
    {
        return "Ya podés ver tus partidos de {$this->category->name}. Te avisamos si cambia algún horario.";
    }

    public function url(): string
    {
        return route('tournaments.show', ['tournament' => $this->category->tournament, 'categoria' => $this->category->id]);
    }

    public function actionText(): string
    {
        return 'Ver el fixture';
    }
}
