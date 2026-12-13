@props(['label', 'value', 'hint' => null, 'tone' => 'default'])

<div {{ $attributes->merge(['class' => 'card']) }}>
    <p class="text-sm text-slate-500">{{ $label }}</p>
    <p @class(['mt-1 whitespace-nowrap text-2xl font-bold xl:text-3xl', 'text-navy-800' => $tone === 'default', 'text-amber-600' => $tone === 'warning'])>{{ $value }}</p>
    @if ($hint) <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p> @endif
</div>
