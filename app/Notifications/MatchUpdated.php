<?php

namespace App\Notifications;

use App\Models\TournamentMatch;

/**
 * A los jugadores de un partido de un fixture publicado.
 *  - 'scheduled': se fijó o cambió el día, la hora o la cancha.
 *  - 'result': se cargó o corrigió el resultado.
 */
class MatchUpdated extends SportNotification
{
    public function __construct(public TournamentMatch $match, public string $change)
    {
        parent::__construct();
    }

    public function category(): string
    {
        return 'tournaments';
    }

    private function vs(): string
    {
        $m = $this->match->loadMissing(['home.team', 'away.team']);

        return ($m->home?->displayName() ?? 'A definir').' vs '.($m->away?->displayName() ?? 'A definir');
    }

    public function title(): string
    {
        return $this->change === 'result'
            ? 'Resultado cargado: '.$this->vs()
            : 'Horario de partido: '.$this->vs();
    }

    public function body(): string
    {
        $m = $this->match->loadMissing(['tournament', 'facility', 'currentResult']);

        if ($this->change === 'result') {
            return "{$m->tournament->name} · {$m->round_name}: ".($m->currentResult?->summary() ?? '').'.';
        }

        return $m->scheduled_at
            ? "{$m->tournament->name} · {$m->round_name}: se juega el ".$m->scheduled_at->translatedFormat('l j \d\e F').' a las '.$m->scheduled_at->format('H:i')
                .($m->facility ? " en {$m->facility->name}" : '').'.'
            : "{$m->tournament->name} · {$m->round_name}: el partido quedó sin horario; te avisamos cuando se reprograme.";
    }

    public function url(): string
    {
        return route('tournaments.show', ['tournament' => $this->match->tournament, 'categoria' => $this->match->tournament_category_id]);
    }
}
