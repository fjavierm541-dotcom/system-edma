<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ComprobantePago;
use App\Models\Pago;
use App\Models\Persona;
use App\Services\Portal\ArchivoPortal;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArchivoPortalController extends Controller
{
    public function fotografia(Request $request, Persona $persona): StreamedResponse
    {
        $usuario = $request->user('web');
        abort_unless($usuario?->activo, 403);

        $propia = (int) $usuario->persona_id === $persona->id
            && ((\App\Services\Seguridad\PermisosSesion::permite($usuario, 'Estudiante') && $persona->estudiante()->exists())
                || (\App\Services\Seguridad\PermisosSesion::permite($usuario, 'Docente') && $persona->empleado?->docente));
        abort_unless(\App\Services\Seguridad\PermisosSesion::permite($usuario, 'Administrador') || $propia, 403);
        abort_unless(filled($persona->foto_perfil), 404);

        return ArchivoPortal::Fotografia->responder($persona->foto_perfil, 'fotografia');
    }

    public function comprobante(Request $request, Pago $pago, ComprobantePago $comprobante): StreamedResponse
    {
        $usuario = $request->user('web');
        abort_unless($usuario?->activo && \App\Services\Seguridad\PermisosSesion::permite($usuario, 'Administrador'), 403);
        abort_unless((int) $comprobante->pago_id === $pago->id, 404);

        return ArchivoPortal::Comprobante->responder(
            $comprobante->ruta_archivo, $comprobante->nombre_original,
            bytes: $comprobante->tamano_bytes
        );
    }
}
