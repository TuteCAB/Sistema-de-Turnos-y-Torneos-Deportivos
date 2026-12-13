<footer class="bg-navy-950 text-slate-400">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-3">
        <div class="space-y-3">
            <x-logo dark />
            <p class="max-w-xs text-sm">Reservas de canchas y organización de torneos para clubes y deportistas.</p>
        </div>
        <div class="text-sm">
            <p class="mb-2 font-semibold text-white">Plataforma</p>
            <ul class="space-y-1.5">
                <li><a href="{{ route('home') }}#disciplinas" class="hover:text-white">Disciplinas</a></li>
                <li><a href="{{ route('home') }}#beneficios" class="hover:text-white">Beneficios</a></li>
                @guest
                    <li><a href="{{ route('register') }}" class="hover:text-white">Crear cuenta</a></li>
                @endguest
            </ul>
        </div>
        <div class="text-sm">
            <p class="mb-2 font-semibold text-white">Proyecto</p>
            <p>Proyecto académico — Laboratorio III.</p>
            <p class="mt-1">La plataforma no procesa pagos: los precios son informativos.</p>
        </div>
    </div>
    <div class="border-t border-white/5 py-4 text-center text-xs">© {{ date('Y') }} SportPlanning</div>
</footer>
