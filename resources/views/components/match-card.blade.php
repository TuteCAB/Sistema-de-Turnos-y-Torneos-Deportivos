@props(['match', 'editable' => false])

{{-- Partido (versión pública y de gestión). En gestión, el contenido extra va en el slot. --}}
@php
    $result = $match->currentResult;
    $side = fn ($reg, $isWinner) => $reg ? e($reg->displayName()) : '<span class="italic text-slate-400">A definir</span>';
@endphp

<div {{ $attributes->merge(['class' => 'rounded-xl bg-white p-3 ring-1 ring-slate-200']) }}>
    @if ($match->is_bye)
        <p class="text-sm text-slate-500">
            <span class="font-semibold text-slate-700">{{ $match->home?->displayName() ?? $match->away?->displayName() }}</span>
            {{ $match->stage?->isKnockout() ? 'pasa de ronda (BYE)' : 'tiene fecha libre' }}
        </p>
    @else
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0 flex-1 space-y-1 text-sm">
                @foreach (['home', 'away'] as $sideKey)
                    @php($reg = $match->{$sideKey})
                    <p @class(['truncate', 'font-bold text-navy-800' => $match->winner_registration_id && $match->winner_registration_id === $reg?->id, 'text-slate-700' => ! ($match->winner_registration_id && $match->winner_registration_id === $reg?->id)])>
                        {!! $side($reg, false) !!}
                    </p>
                @endforeach
            </div>
            <div class="shrink-0 text-right">
                @if ($result)
                    <p class="font-mono text-sm font-bold text-navy-800">{{ $result->summary() }}</p>
                @endif
                <p class="text-xs text-slate-500">
                    @if ($match->scheduled_at)
                        {{ $match->scheduled_at->translatedFormat('D j/m H:i') }}@if ($match->facility) · {{ $match->facility->name }}@endif
                    @elseif (! $result)
                        Sin programar
                    @endif
                </p>
            </div>
        </div>
    @endif
    {{ $slot }}
</div>
