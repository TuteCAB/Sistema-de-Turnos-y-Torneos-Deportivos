@props(['slug'])

{{-- Íconos lineales simples por disciplina; las disciplinas nuevas usan el genérico. --}}
<svg {{ $attributes->merge(['class' => 'h-7 w-7']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($slug)
        @case('padel')
            <ellipse cx="10" cy="9" rx="6" ry="6.5"/><path d="M13.5 14.2 19 20.5"/><circle cx="8" cy="8" r=".6"/><circle cx="11" cy="7" r=".6"/><circle cx="10" cy="10.5" r=".6"/><circle cx="19" cy="6" r="1.6"/>
            @break
        @case('futbol')
            <circle cx="12" cy="12" r="9"/><path d="m12 7.5 3.8 2.8-1.5 4.4H9.7l-1.5-4.4L12 7.5Z"/><path d="M12 3v4.5M20.4 9.3l-4.6 1M17.3 19.3l-3-4.6M6.7 19.3l3-4.6M3.6 9.3l4.6 1"/>
            @break
        @case('tenis')
            <circle cx="12" cy="12" r="9"/><path d="M5.6 5.6a9 9 0 0 1 0 12.8M18.4 5.6a9 9 0 0 0 0 12.8"/>
            @break
        @case('basquet')
            <circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3v18M5.6 5.6c3.2 3.2 3.2 9.6 0 12.8M18.4 5.6c-3.2 3.2-3.2 9.6 0 12.8"/>
            @break
        @case('voley')
            <circle cx="12" cy="12" r="9"/><path d="M12 3c0 5 2 8 7.8 10.5M12 12c-4.5 2.4-6.6 5.3-6.6 7.6M12 12c4.3-2.6 3.8-6.7 2.6-8.6M12 12 3.3 9.8"/>
            @break
        @case('hockey')
            <path d="M8 3v13.5a3.5 3.5 0 0 1-3.5 3.5H3"/><path d="M16 3v13.5a3.5 3.5 0 0 0 3.5 3.5H21"/><circle cx="12" cy="18.5" r="1.8"/>
            @break
        @default
            <circle cx="12" cy="12" r="9"/><path d="M8 12h8M12 8v8"/>
    @endswitch
</svg>
