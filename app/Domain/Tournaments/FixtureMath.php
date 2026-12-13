<?php

namespace App\Domain\Tournaments;

use InvalidArgumentException;

/**
 * Algoritmos puros (sin base de datos) para armar fixtures. Trabajan con ids de
 * participantes ya ordenados por cabeza de serie (el primero es el mejor sembrado).
 */
final class FixtureMath
{
    /**
     * Todos contra todos por el método del círculo. Con cantidad impar se agrega un
     * "libre" (null): quien juega contra null descansa esa fecha.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<int, array{0: ?int, 1: ?int}>> fechas → partidos [local, visitante]
     */
    public static function roundRobin(array $ids): array
    {
        $ids = array_values($ids);
        if (count($ids) < 2) {
            throw new InvalidArgumentException('Se necesitan al menos 2 participantes.');
        }
        if (count($ids) % 2 === 1) {
            $ids[] = null;
        }

        $n = count($ids);
        $rounds = [];
        $rotation = $ids;

        for ($r = 0; $r < $n - 1; $r++) {
            $pairs = [];
            for ($i = 0; $i < $n / 2; $i++) {
                $a = $rotation[$i];
                $b = $rotation[$n - 1 - $i];
                // Se alterna la localía para equilibrarla.
                $pairs[] = ($r % 2 === 0 || $i > 0) ? [$a, $b] : [$b, $a];
            }
            $rounds[] = $pairs;

            // El primero queda fijo; el resto rota una posición.
            $fixed = array_shift($rotation);
            $last = array_pop($rotation);
            array_unshift($rotation, $last);
            array_unshift($rotation, $fixed);
        }

        return $rounds;
    }

    /** Orden estándar de cabezas de serie en un cuadro (1 y 2 solo pueden cruzarse en la final). @return array<int, int> */
    public static function seedOrder(int $size): array
    {
        if ($size < 2 || ($size & ($size - 1)) !== 0) {
            throw new InvalidArgumentException('El tamaño del cuadro debe ser potencia de 2.');
        }

        $order = [1, 2];
        while (count($order) < $size) {
            $next = [];
            $sum = count($order) * 2 + 1;
            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $sum - $seed;
            }
            $order = $next;
        }

        return $order;
    }

    public static function bracketSize(int $participants): int
    {
        $size = 2;
        while ($size < $participants) {
            $size *= 2;
        }

        return $size;
    }

    /**
     * Primera ronda de eliminación directa. Los lugares sobrantes (BYE) quedan para
     * los mejores sembrados, que pasan de ronda automáticamente.
     *
     * @param  array<int, int>  $seededIds
     * @return array<int, array{0: ?int, 1: ?int}>
     */
    public static function knockoutFirstRound(array $seededIds): array
    {
        $seededIds = array_values($seededIds);
        if (count($seededIds) < 2) {
            throw new InvalidArgumentException('Se necesitan al menos 2 participantes.');
        }

        $order = self::seedOrder(self::bracketSize(count($seededIds)));
        $pairs = [];
        for ($i = 0; $i < count($order); $i += 2) {
            $pairs[] = [$seededIds[$order[$i] - 1] ?? null, $seededIds[$order[$i + 1] - 1] ?? null];
        }

        return $pairs;
    }

    /**
     * Reparto en grupos "en serpiente" para equilibrar cabezas de serie
     * (A B C C B A A B C …).
     *
     * @param  array<int, int>  $seededIds
     * @return array<int, array<int, int>>
     */
    public static function snakeGroups(array $seededIds, int $groups): array
    {
        if ($groups < 1) {
            throw new InvalidArgumentException('Cantidad de grupos inválida.');
        }

        $result = array_fill(0, $groups, []);
        foreach (array_values($seededIds) as $i => $id) {
            $row = intdiv($i, $groups);
            $col = $i % $groups;
            $result[$row % 2 === 0 ? $col : $groups - 1 - $col][] = $id;
        }

        return $result;
    }

    public static function knockoutRoundName(int $matchesInRound): string
    {
        return match ($matchesInRound) {
            1 => 'Final',
            2 => 'Semifinal',
            4 => 'Cuartos de final',
            8 => 'Octavos de final',
            16 => '16avos de final',
            default => "Ronda de {$matchesInRound}",
        };
    }

    public static function groupName(int $index): string
    {
        return chr(ord('A') + $index);
    }
}
