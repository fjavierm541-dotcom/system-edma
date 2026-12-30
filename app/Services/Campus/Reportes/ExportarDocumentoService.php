<?php

namespace App\Services\Campus\Reportes;

use Dompdf\Dompdf;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

final class ExportarDocumentoService
{
    public function descargar(string $nombre, string $formato, array $info, array $reporte): StreamedResponse
    {
        $columnas = $reporte['columnas'];
        $filas = $reporte['filas'];
        if ($formato === 'pdf') {
            $pdf = new Dompdf(['isRemoteEnabled' => false, 'isJavascriptEnabled' => false]);
            $pdf->setPaper('A4', count($columnas) > 6 ? 'landscape' : 'portrait');
            $pdf->loadHtml(view('campus.aulas.reportes.pdf', compact('info', 'columnas', 'filas'))->render());
            $pdf->render();
            $bytes = $pdf->output();
            $mime = 'application/pdf';
        } else {
            $bytes = $this->excel($info, $columnas, $filas);
            $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }

        return response()->streamDownload(static function () use ($bytes) {
            echo $bytes;
        }, "$nombre.$formato", ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function excel(array $info, array $columnas, $filas): string
    {
        $hoja = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="12" width="25" customWidth="1"/></cols><sheetData>';
        foreach ($info as $clave => $valor) {
            $hoja .= $this->fila([$clave, $valor]);
        }
        $hoja .= $this->fila($columnas);
        foreach ($filas as $fila) {
            $hoja .= $this->fila(array_intersect_key($fila, $columnas));
        }
        $ruta = tempnam(sys_get_temp_dir(), 'edma');
        try {
            $zip = new ZipArchive();
            if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('No se pudo preparar el documento.');
            }
            $ns = 'http://schemas.openxmlformats.org';
            $rel = "$ns/officeDocument/2006/relationships";
            $zip->addFromString('[Content_Types].xml', "<Types xmlns='$ns/package/2006/content-types'><Default Extension='rels' ContentType='application/vnd.openxmlformats-package.relationships+xml'/><Override PartName='/xl/workbook.xml' ContentType='application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml'/><Override PartName='/xl/worksheets/sheet1.xml' ContentType='application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml'/></Types>");
            foreach (['_rels/.rels' => ['officeDocument','xl/workbook.xml'], 'xl/_rels/workbook.xml.rels' => ['worksheet','worksheets/sheet1.xml']] as $archivo => [$tipo, $destino]) {
                $zip->addFromString($archivo, "<Relationships xmlns='$ns/package/2006/relationships'><Relationship Id='r1' Type='$rel/$tipo' Target='$destino'/></Relationships>");
            }
            $zip->addFromString('xl/workbook.xml', "<workbook xmlns='$ns/spreadsheetml/2006/main' xmlns:r='$rel'><sheets><sheet name='Campus EDMA' sheetId='1' r:id='r1'/></sheets></workbook>");
            $zip->addFromString('xl/worksheets/sheet1.xml', $hoja.'</sheetData></worksheet>');
            if (! $zip->close()) {
                throw new \RuntimeException('Error al generar Excel.');
            }

            return file_get_contents($ruta);
        } finally {
            unlink($ruta);
        }
    }
    private function fila(array $datos): string
    {
        $xml = '<row>';
        foreach ($datos as $campo => $dato) {
            if (in_array($campo, ['maximo','puntos','presentes','ausencias','tardanzas','justificadas'], true) && is_numeric($dato)) {
                $xml .= "<c><v>$dato</v></c>";
            } else {
                $texto = htmlspecialchars((string) $dato, ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
                $xml .= '<c t="inlineStr"><is><t>'.$texto.'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }
}
