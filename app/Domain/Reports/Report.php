<?php

namespace App\Domain\Reports;

/**
 * Un reporte tabular, independiente del formato de salida. Hoy se exporta a CSV
 * (CsvExporter); un PdfExporter futuro recibe el mismo objeto sin cambiar los reportes.
 */
interface Report
{
    public function title(): string;

    /** Nombre de archivo sin extensión (solo [a-z0-9-]). */
    public function filename(): string;

    /** @return array<int, string> */
    public function headings(): array;

    /** @return iterable<int, array<int, scalar|null>> */
    public function rows(): iterable;
}
