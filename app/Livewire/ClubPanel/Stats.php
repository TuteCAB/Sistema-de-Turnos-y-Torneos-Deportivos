<?php

namespace App\Livewire\ClubPanel;

use App\Domain\Reports\ClubReports;
use App\Domain\Reports\ClubStats;
use App\Domain\Reports\Period;
use App\Livewire\Concerns\HasReportFilters;
use App\Livewire\Concerns\InteractsWithClub;
use App\Models\Club;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Stats extends Component
{
    use HasReportFilters, InteractsWithClub;

    #[Locked]
    public Club $club;

    public function mount(Club $club): void
    {
        $this->club = $club;
        $this->authorize('viewReports', $club);
    }

    public function render()
    {
        $period = $this->period();
        $stats = new ClubStats($this->club, $period, $this->sportId());

        return view('livewire.club-panel.stats', [
            'period' => $period,
            'presets' => Period::PRESETS,
            'sports' => $this->club->sports()->orderBy('sort_order')->get(),
            'summary' => $stats->summary(),
            'reports' => ClubReports::TYPES,
            'exportQuery' => $this->exportQuery(),
        ])->title('Estadísticas · '.$this->club->name);
    }
}
