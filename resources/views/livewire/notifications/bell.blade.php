<div class="relative" x-data="{ open: false }" wire:poll.30s>
    <button type="button" x-on:click="open = !open" x-on:click.outside="open = false"
            class="relative rounded-full p-2 text-slate-300 hover:bg-white/10 hover:text-white"
            aria-label="Avisos{{ $unread ? ': '.$unread.' sin leer' : '' }}" :aria-expanded="open">
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/>
        </svg>
        @if ($unread)
            <span class="absolute right-0.5 top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white">{{ $unread > 9 ? '9+' : $unread }}</span>
        @endif
    </button>

    <div x-cloak x-show="open" x-transition
         class="absolute right-0 z-40 mt-2 w-80 overflow-hidden rounded-xl bg-white text-sm text-slate-700 shadow-lg ring-1 ring-slate-200 sm:w-96">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5">
            <p class="font-semibold text-slate-900">Avisos</p>
            @if ($unread)
                <button type="button" wire:click="markAllRead" class="text-xs font-semibold text-volt-600 hover:underline">Marcar todo como leído</button>
            @endif
        </div>
        <ul class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
            @forelse ($latest as $n)
                <li wire:key="bell-{{ $n->id }}">
                    <button type="button" wire:click="open('{{ $n->id }}')" @class(['block w-full px-4 py-3 text-left hover:bg-slate-50', 'bg-volt-50/50' => ! $n->read_at])>
                        <p class="flex items-start gap-2 font-semibold text-slate-800">
                            @unless ($n->read_at) <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-volt-500" aria-label="sin leer"></span> @endunless
                            {{ $n->data['title'] ?? 'Aviso' }}
                        </p>
                        <p class="mt-0.5 line-clamp-2 text-slate-500">{{ $n->data['body'] ?? '' }}</p>
                        <p class="mt-1 text-xs text-slate-400">{{ $n->created_at->diffForHumans() }}</p>
                    </button>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-slate-500">No tenés avisos.</li>
            @endforelse
        </ul>
        <a href="{{ route('notifications') }}" class="block border-t border-slate-100 px-4 py-2.5 text-center text-sm font-semibold text-volt-600 hover:bg-slate-50">Ver todos y preferencias</a>
    </div>
</div>
