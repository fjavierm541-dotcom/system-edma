<?php

namespace App\Services\Seguridad;

class NormalizarCodigoEdmaService
{
    public function ejecutar(string $codigo): string
    {
        $codigo = strtoupper(trim($codigo));
        $codigo = str_replace([' ', '-'], '', $codigo);

        if (str_starts_with($codigo, 'EDMA')) {
            $codigo = substr($codigo, 4);
        }

        if (preg_match('/^DOC(\d{4})(\d{4})$/', $codigo, $partes)) {
            return sprintf('EDMA-DOC-%s-%s', $partes[1], $partes[2]);
        }

        if (preg_match('/^EMP(\d{4})(\d{4})$/', $codigo, $partes)) {
            return sprintf('EDMA-EMP-%s-%s', $partes[1], $partes[2]);
        }

        if (preg_match('/^(\d{4})(\d{4})$/', $codigo, $partes)) {
            return sprintf('EDMA-%s-%s', $partes[1], $partes[2]);
        }

        return '__CODIGO_EDMA_INVALIDO__';
    }
}
