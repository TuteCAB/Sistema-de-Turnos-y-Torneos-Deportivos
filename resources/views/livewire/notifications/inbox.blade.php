<div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-[1fr_20rem]">
    <section class="min-w-0 space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h1 class="text-4xl font-bold uppercase text-navy-800">Avisos</h1>
            <div class="flex items-center gap-3">
                <div class="flex gap-1 rounded-lg bg-white p-1 ring-1 ring-slate-200">
                    @foreach (['todos' => 'Todos', 'sin-leer' => 'Sin leer'] as $value => $label)
                        <button type="button" wire:click="$set('filter', '{{ $value }}')"
                                @class(['rounded-md px-3 py-1.5 text-sm font-semibold', 'bg-navy-800 text-white' => $filter === $value, 'text-slate-600 hover:bg-slate-100' => $filter !== $value])>{{ $label }}</button>
                    @endforeach
                </div>
                <button type="button" wire:click="markAllRead" class="text-sm font-semibold text-volt-600 hover:underline">Marcar todo como leído</button>
            </div>
        </div>

        <ul class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200">
            @forelse ($notifications as $n)
                <li wire:key="n-{{ $n->id }}" @class(['flex items-start gap-4 px-5 py-4', 'bg-volt-50/40' => ! $n->read_at])>
                    <span @class(['mt-2 h-2.5 w-2.5 shrink-0 rounded-full', 'bg-volt-500' => ! $n->read_at, 'bg-slate-200' => $n->read_at])></span>
                    <div class="min-w-0 flex-1">
                        <button type="button" wire:click="open('{{ $n->id }}')" class="text-left font-semibold text-slate-800 hover:underline">{{ $n->data['title'] ?? 'Aviso' }}</button>
                        <p class="text-sm text-slate-600">{{ $n->data['body'] ?? '' }}</p>
                        <p class="mt-1 text-xs text-slate-400">{{ $n->created_at->translatedFormat('j M Y, H:i') }} · {{ $n->created_at->diffForHumans() }}</p>
                    </div>
                    <button type="button" wire:click="toggleRead('{{ $n->id }}')" class="shrink-0 text-xs font-semibold text-slate-500 hover:text-navy-800">
                        {{ $n->read_at ? 'Marcar sin leer' : 'Marcar leído' }}
                    </button>
                </li>
            @empty
                <li class="px-5 py-10 text-center text-slate-500">{{ $filter === 'sin-leer' ? 'No tenés avisos sin leer.' : 'Todavía no recibiste avisos.' }}</li>
            @endforelse
        </ul>
        {{ $notifications->links() }}
    </section>

    <aside>
        <form wire:submit="savePreferences" class="card space-y-4 lg:sticky lg:top-6">
            <h2 class="text-xl font-bold uppercase text-navy-800">Correos que querés recibir</h2>
            <p class="text-sm text-slate-500">Los avisos dentro de SportPlanning se muestran siempre. Los correos de tu cuenta (verificación, recuperar contraseña) no se pueden apagar.</p>
            @foreach ($categories as $key => $label)
                <label class="flex items-start gap-3 text-sm text-slate-700">
                    <input type="checkbox" wire:model="preferences.{{ $key }}" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-volt-500">
                    {{ $label }}
                </label>
            @endforeach
            <button type="submit" class="btn-primary w-full">Guardar preferencias</button>
        </form>
    </aside>
</div>
