<?php

namespace App\Domain\Reports\Exporters;

use App\Domain\Reports\Report;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV pensado para abrirse con doble clic en Excel en español:
 *  - UTF-8 con BOM (tildes y ñ correctas);
 *  - separador ";" (en configuración regional argentina la coma es decimal);
 *  - decimales con coma;
 *  - protección contra "inyección de fórmulas": una celda que empieza con = + - @ (o tab / CR)
 *    se antepone con un apóstrofo para que Excel no la ejecute.
 * Se genera en streaming: no carga todo el reporte en memoria.
 */
class CsvExporter
{
    public const DELIMITER = ';';

    public function download(Report $report): StreamedResponse
    {
        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $report->headings(), self::DELIMITER, '"', '');

            foreach ($report->rows() as $row) {
                fputcsv($out, array_map([self::class, 'cell'], $row), self::DELIMITER, '"', '');
            }

            fclose($out);
        }, $report->filename().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }
        if (is_float($value)) {
            return number_format($value, 2, ',', '');
        }

        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
