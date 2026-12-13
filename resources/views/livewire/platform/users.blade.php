<div class="mx-auto max-w-7xl space-y-6 px-4 py-10 sm:px-6">
    <div>
        <a href="{{ route('platform.dashboard') }}" class="text-sm font-medium text-volt-600 hover:underline">← Plataforma</a>
        <h1 class="mt-1 text-4xl font-bold uppercase text-navy-800">Usuarios</h1>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <label class="sr-only" for="search">Buscar</label>
        <input id="search" type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por nombre o email" class="field-input sm:max-w-sm">
        <label class="sr-only" for="status">Estado</label>
        <select id="status" wire:model.live="status" class="field-input sm:w-48">
            <option value="">Todos los estados</option>
            <option value="active">Activos</option>
            <option value="suspended">Suspendidos</option>
        </select>
        <span wire:loading class="self-center text-sm text-slate-500">Buscando…</span>
    </div>

    <div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-slate-200">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-4 py-3">Usuario</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Alta</th>
                    <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($users as $u)
                    <tr wire:key="user-{{ $u->id }}">
                        <td class="px-4 py-3 font-medium text-slate-800">
                            {{ $u->name }}
                            @if ($u->isPlatformAdmin()) <span class="badge ml-1 bg-navy-50 text-navy-700">Admin</span> @endif
                        </td>
                        <td class="px-4 py-3 text-slate-600">
                            {{ $u->email }}
                            @unless ($u->hasVerifiedEmail()) <span class="badge ml-1 bg-amber-50 text-amber-700">Sin verificar</span> @endunless
                        </td>
                        <td class="px-4 py-3">
                            <span @class(['badge', 'bg-emerald-50 text-emerald-700' => $u->isActive(), 'bg-red-50 text-red-700' => ! $u->isActive()])>{{ $u->status->label() }}</span>
                        </td>
                        <td class="px-4 py-3 text-slate-500">{{ $u->created_at->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            @if (! $u->isPlatformAdmin() && ! $u->is(auth()->user()))
                                @if ($u->isActive())
                                    <button type="button" class="font-semibold text-red-600 hover:underline"
                                            wire:click="setStatus({{ $u->id }}, 'suspended')"
                                            wire:confirm="¿Suspender a {{ $u->name }}? Se cerrarán todas sus sesiones.">Suspender</button>
                                @else
                                    <button type="button" class="font-semibold text-emerald-700 hover:underline"
                                            wire:click="setStatus({{ $u->id }}, 'active')">Reactivar</button>
                                @endif
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No se encontraron usuarios.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $users->links() }}
</div>
