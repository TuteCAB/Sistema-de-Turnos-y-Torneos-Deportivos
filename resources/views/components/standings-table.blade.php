@props(['rows', 'scoring' => 'sets', 'qualifiers' => 0])

{{-- Tabla de posiciones. Columnas según el tipo de puntuación de la disciplina. --}}
<div class="overflow-x-auto rounded-xl ring-1 ring-slate-200">
    <table class="min-w-full divide-y divide-slate-100 bg-white text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
            <tr>
                <th class="px-3 py-2 text-left">#</th>
                <th class="px-3 py-2 text-left">Participante</th>
                <th class="px-2 py-2" title="Partidos jugados">PJ</th>
                <th class="px-2 py-2" title="Ganados">G</th>
                <th class="px-2 py-2" title="Empatados">E</th>
                <th class="px-2 py-2" title="Perdidos">P</th>
                @if ($scoring === 'sets')
                    <th class="px-2 py-2" title="Sets a favor / en contra">Sets</th>
                    <th class="px-2 py-2" title="Diferencia de sets">DS</th>
                    <th class="px-2 py-2" title="Games a favor / en contra">Games</th>
                @else
                    <th class="px-2 py-2" title="A favor / en contra">{{ $scoring === 'goals' ? 'Goles' : 'Puntos' }}</th>
                    <th class="px-2 py-2" title="Diferencia">Dif</th>
                @endif
                <th class="px-3 py-2" title="Puntos de la tabla">Pts</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-center">
            @foreach ($rows as $row)
                <tr @class(['bg-emerald-50/60' => $qualifiers && $row->position <= $qualifiers])>
                    <td class="px-3 py-2 text-left font-semibold text-slate-500">{{ $row->position }}</td>
                    <td class="px-3 py-2 text-left font-medium text-slate-800">{{ $row->registration->displayName() }}</td>
                    <td class="px-2 py-2">{{ $row->played }}</td>
                    <td class="px-2 py-2">{{ $row->won }}</td>
                    <td class="px-2 py-2">{{ $row->drawn }}</td>
                    <td class="px-2 py-2">{{ $row->lost }}</td>
                    @if ($scoring === 'sets')
                        <td class="px-2 py-2">{{ $row->sets_for }}-{{ $row->sets_against }}</td>
                        <td class="px-2 py-2">{{ $row->sets_for - $row->sets_against }}</td>
                        <td class="px-2 py-2">{{ $row->games_for }}-{{ $row->games_against }}</td>
                    @else
                        <td class="px-2 py-2">{{ $row->score_for }}-{{ $row->score_against }}</td>
                        <td class="px-2 py-2">{{ $row->score_for - $row->score_against }}</td>
                    @endif
                    <td class="px-3 py-2 font-bold text-navy-800">{{ $row->points }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
