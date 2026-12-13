<div class="mx-auto max-w-4xl space-y-8 px-4 py-10 sm:px-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-4xl font-bold uppercase text-navy-800">Mis reservas</h1>
        <a href="{{ route('clubs.index') }}" class="btn-primary">Reservar un turno</a>
    </div>

    <section class="space-y-3">
        <h2 class="text-xl font-bold uppercase text-navy-800">Próximas</h2>
        @error('reservation') <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</div> @enderror

        @forelse ($upcoming as $r)
            <article wire:key="up-{{ $r->id }}" class="card">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex gap-4">
                        <div class="flex w-16 shrink-0 flex-col items-center rounded-xl bg-navy-800 py-2 text-white">
                            <span class="text-xs uppercase">{{ $r->starts_at->translatedFormat('D') }}</span>
                            <span class="text-2xl font-bold">{{ $r->starts_at->format('d') }}</span>
                            <span class="text-xs">{{ $r->starts_at->translatedFormat('M') }}</span>
                        </div>
                        <div>
                            <p class="text-lg font-bold text-navy-800">{{ $r->starts_at->format('H:i') }}–{{ $r->ends_at->format('H:i') }} · {{ $r->facility->name }}</p>
                            <p class="text-sm text-slate-600"><a href="{{ route('clubs.show', $r->club) }}" class="hover:underline">{{ $r->club->name }}</a> · {{ $r->sport->name }}</p>
                            <p class="mt-1 text-sm text-slate-500">Código <span class="font-mono font-semibold text-slate-700">{{ $r->code }}</span> · $ {{ number_format($r->price, 0, ',', '.') }}</p>
                        </div>
                    </div>
                    <div class="text-right">
                        <span class="badge {{ $r->status->badgeClasses() }}">{{ $r->isAwaitingClub() ? 'Esperando al club' : $r->status->label() }}</span>
                        @if ($cancelling !== $r->id)
                            <div class="mt-3">
                                @if ($r->cancel_blocker)
                                    <p class="max-w-56 text-xs text-slate-500">{{ $r->cancel_blocker }}</p>
                                @else
                                    <button type="button" wire:click="startCancel({{ $r->id }})" class="text-sm font-semibold text-red-600 hover:underline">Cancelar</button>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                @if ($cancelling === $r->id)
                    <form wire:submit="cancel" class="mt-4 flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-end">
                        <div class="flex-1">
                            <label for="reason" class="field-label">Motivo (opcional)</label>
                            <input id="reason" wire:model="reason" maxlength="190" class="field-input">
                        </div>
                        <button type="button" wire:click="$set('cancelling', null)" class="btn-ghost">Volver</button>
                        <button type="submit" class="btn-danger" wire:loading.attr="disabled">Confirmar cancelación</button>
                    </form>
                @endif
            </article>
        @empty
            <div class="card text-slate-600">No tenés reservas próximas.</div>
        @endforelse
    </section>

    <section class="space-y-3">
        <h2 class="text-xl font-bold uppercase text-navy-800">Historial</h2>
        @if ($history->isEmpty())
            <p class="text-sm text-slate-500">Todavía no hay reservas en tu historial.</p>
        @else
            <div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-slate-200">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                        <tr><th class="px-4 py-3">Fecha</th><th class="px-4 py-3">Club / Instalación</th><th class="px-4 py-3">Código</th><th class="px-4 py-3">Estado</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($history as $r)
                            <tr wire:key="h-{{ $r->id }}">
                                <td class="px-4 py-3">{{ $r->starts_at->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3">{{ $r->club->name }} · {{ $r->facility->name }}</td>
                                <td class="px-4 py-3 font-mono">{{ $r->code }}</td>
                                <td class="px-4 py-3">
                                    <span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                                    @if ($r->cancellation_reason) <span class="block text-xs text-slate-500">{{ $r->cancellation_reason }}</span> @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $history->links() }}
        @endif
    </section>
</div>
