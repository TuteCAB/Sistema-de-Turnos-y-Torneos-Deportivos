<?php

namespace App\Livewire\Concerns;

use App\Domain\Reports\Period;
use App\Models\Sport;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Filtros compartidos por las pantallas de estadísticas (en la URL, para poder compartir el link). */
trait HasReportFilters
{
    #[Url(as: 'periodo')]
    public string $preset = '30d';

    #[Url(as: 'desde')]
    public string $from = '';

    #[Url(as: 'hasta')]
    public string $to = '';

    #[Url(as: 'deporte')]
    public string $sport = '';

    public function updatedPreset(string $value): void
    {
        if ($value === 'custom' && ($this->from === '' || $this->to === '')) {
            $this->from = now()->subDays(29)->toDateString();
            $this->to = now()->toDateString();
        }
    }

    /** Período válido; si el personalizado es inválido, muestra el error y usa los últimos 30 días. */
    protected function period(): Period
    {
        $this->resetErrorBag(['from', 'to']);

        try {
            return Period::resolve(array_key_exists($this->preset, Period::PRESETS) ? $this->preset : '30d', $this->from, $this->to);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return Period::resolve('30d');
        }
    }

    protected function sportId(): ?int
    {
        return $this->sport !== '' ? Sport::where('slug', $this->sport)->value('id') : null;
    }

    /** Parámetros para los links de descarga CSV (mismos filtros que la pantalla). @return array<string, string> */
    protected function exportQuery(): array
    {
        return array_filter([
            'periodo' => $this->preset,
            'desde' => $this->preset === 'custom' ? $this->from : null,
            'hasta' => $this->preset === 'custom' ? $this->to : null,
            'deporte' => $this->sport ?: null,
        ]);
    }
}
