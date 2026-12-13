<?php

namespace App\Livewire\Platform;

use App\Domain\Reports\Period;
use App\Domain\Reports\PlatformStats;
use App\Livewire\Concerns\HasReportFilters;
use App\Models\Sport;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Estadísticas de la plataforma')]
class Stats extends Component
{
    use HasReportFilters;

    public function render()
    {
        $period = $this->period();
        $stats = new PlatformStats($period, $this->sportId());

        return view('livewire.platform.stats', [
            'period' => $period,
            'presets' => Period::PRESETS,
            'sports' => Sport::active()->get(),
            'kpis' => $stats->kpis(),
            'daily' => $stats->daily(),
            'signups' => $stats->signups(),
            'byClub' => $stats->byClub(),
            'bySport' => $stats->bySport(),
            'exportQuery' => $this->exportQuery(),
        ]);
    }
}
