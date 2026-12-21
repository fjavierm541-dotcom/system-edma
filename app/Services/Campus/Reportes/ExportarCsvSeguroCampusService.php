<?php

namespace App\Services\Campus\Reportes;

use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportarCsvSeguroCampusService
{
    public function descargar(string $nombre, array $columnas, Collection $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($columnas, $filas): void {
            $salida = fopen('php://output', 'wb');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, array_values($columnas), ';', '"', '\\');
            foreach ($filas as $fila) {
                $valores = [];
                foreach (array_keys($columnas) as $campo) {
                    $valores[] = $this->sanitizar($fila[$campo] ?? null);
                }
                fputcsv($salida, $valores, ';', '"', '\\');
            }
            fclose($salida);
        }, $nombre, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sanitizar(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }
        $texto = (string) $valor;
        if (preg_match('/^[\s]*[=+\-@]/u', $texto) || str_starts_with($texto, "\t") || str_starts_with($texto, "\r")) {
            return "'{$texto}";
        }

        return $texto;
    }
}
