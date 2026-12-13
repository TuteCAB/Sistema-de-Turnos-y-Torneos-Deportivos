{{-- Notificaciones breves: mensajes flash de la sesión y eventos "notify" de Livewire --}}
<div x-data="{
        items: [],
        push(message, type = 'success') {
            const id = Date.now() + Math.random();
            this.items.push({ id, message, type });
            setTimeout(() => this.items = this.items.filter(i => i.id !== id), 5000);
        }
     }"
     x-init="@if (session('status')) push(@js(session('status'))) @endif"
     x-on:notify.window="push($event.detail.message, $event.detail.type ?? 'success')"
     class="pointer-events-none fixed inset-x-0 bottom-4 z-50 flex flex-col items-center gap-2 px-4 sm:items-end sm:px-6"
     aria-live="polite">
    <template x-for="item in items" :key="item.id">
        <div x-transition.opacity
             class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl px-4 py-3 text-sm font-medium text-white shadow-lg"
             :class="item.type === 'error' ? 'bg-red-600' : 'bg-navy-800'">
            <svg x-show="item.type !== 'error'" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
            <span x-text="item.message"></span>
        </div>
    </template>
</div>
