@props([
    'title',
    'type' => 'bar',
    'labels' => [],
    'data' => [],
    'label' => '',
    'format' => 'int',
    'horizontal' => false,
    'max' => null,
    'height' => 'h-64',
    'empty' => 'No hay datos en el período.',
])

{{-- Gráfico de una sola serie + tabla equivalente (accesibilidad y valores exactos). --}}
@php
    $config = ['type' => $type, 'labels' => array_values($labels), 'data' => array_values($data), 'label' => $label, 'format' => $format, 'horizontal' => $horizontal, 'max' => $max];
    $fmt = fn ($v) => match ($format) {
        'money' => '$ '.number_format((float) $v, 0, ',', '.'),
        'percent' => number_format((float) $v, 1, ',', '.').' %',
        default => number_format((float) $v, 0, ',', '.'),
    };
    $hasData = collect($data)->contains(fn ($v) => (float) $v > 0);
@endphp

<section {{ $attributes->merge(['class' => 'card']) }}>
    <h3 class="text-lg font-bold uppercase text-navy-800">{{ $title }}</h3>

    @if (! $hasData)
        <p class="mt-6 rounded-lg bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">{{ $empty }}</p>
    @else
        <div wire:key="chart-{{ md5(json_encode($config)) }}" class="{{ $height }} relative mt-4"
             x-data="{ chart: null, init() { this.chart = window.spChart(this.$refs.canvas, @js($config)) }, destroy() { this.chart?.destroy() } }">
            <canvas x-ref="canvas" role="img" aria-label="{{ $title }}"></canvas>
        </div>

        <details class="mt-3 text-sm">
            <summary class="cursor-pointer font-semibold text-volt-600">Ver como tabla</summary>
            <div class="mt-2 max-h-64 overflow-y-auto">
                <table class="w-full text-left">
                    <thead class="text-xs uppercase text-slate-500"><tr><th class="py-1">—</th><th class="py-1 text-right">{{ $label }}</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach (array_values($labels) as $i => $l)
                            <tr><td class="py-1 text-slate-700">{{ $l }}</td><td class="py-1 text-right font-medium">{{ $fmt(array_values($data)[$i] ?? 0) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</section>
