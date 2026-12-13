@props(['dark' => false, 'size' => 'md', 'compact' => false])

@php
    $mark = $size === 'lg' ? 'h-11 w-11' : 'h-9 w-9';
    $text = $size === 'lg' ? 'text-3xl' : 'text-2xl';
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    {{-- Isotipo: cancha vista desde arriba con la "S" del recorrido de la pelota --}}
    <svg class="{{ $mark }} shrink-0" viewBox="0 0 40 40" fill="none" aria-hidden="true">
        <rect x="1" y="1" width="38" height="38" rx="10" class="fill-volt-500"/>
        <rect x="8" y="7" width="24" height="26" rx="2.5" stroke="white" stroke-opacity=".55" stroke-width="1.6"/>
        <path d="M8 20h24" stroke="white" stroke-opacity=".55" stroke-width="1.6"/>
        <path d="M26.5 12.5c-1.6-1.6-6.4-2.4-8.4-.2-2.6 2.9 1 5.6 3.8 7 3.2 1.6 5.8 4.4 2.8 7.2-2.3 2.1-7 1.3-8.6-.6" stroke="white" stroke-width="2.6" stroke-linecap="round"/>
        <circle cx="27.5" cy="27.5" r="2.4" fill="white"/>
    </svg>
    <span class="{{ $text }} {{ $compact ? 'hidden min-[400px]:inline' : '' }} font-display font-bold uppercase leading-none tracking-wide {{ $dark ? 'text-white' : 'text-navy-800' }}"
          style="font-family: var(--font-display)">
        Sport<span class="text-volt-500">Planning</span>
    </span>
</span>
