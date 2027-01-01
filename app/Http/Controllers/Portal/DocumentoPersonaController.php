<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\DocumentoPersona;
use App\Models\Persona;
use Illuminate\Http\RedirectResponse;
use App\Services\Portal\ArchivoPortal;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentoPersonaController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Ver documento
    |--------------------------------------------------------------------------
    */

    public function ver(
        Persona $persona,
        DocumentoPersona $documento
    ): StreamedResponse {
        $this->comprobarPertenencia(
            $persona,
            $documento
        );

        return ArchivoPortal::Documento->responder(
            $documento->ruta_archivo, $documento->nombre_original,
            false, $persona->id, $documento->tamano_bytes
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Descargar documento
    |--------------------------------------------------------------------------
    */

    public function descargar(
        Persona $persona,
        DocumentoPersona $documento
    ): StreamedResponse {
        $this->comprobarPertenencia(
            $persona,
            $documento
        );

        return ArchivoPortal::Documento->responder(
            $documento->ruta_archivo, $documento->nombre_original,
            true, $persona->id, $documento->tamano_bytes
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Cambiar verificación
    |--------------------------------------------------------------------------
    */

    public function cambiarVerificacion(
        Persona $persona,
        DocumentoPersona $documento
    ): RedirectResponse {
        $this->comprobarPertenencia(
            $persona,
            $documento
        );

        $nuevoEstado =
            !$documento->verificado;

        $documento->update([
            'verificado' =>
                $nuevoEstado,

            'verificado_at' =>
                $nuevoEstado
                    ? now()
                    : null,

            'verificado_por' =>
                $nuevoEstado
                    ? auth()->id()
                    : null,
        ]);

        return back()->with(
            'success',
            $nuevoEstado
                ? 'El documento fue marcado como verificado.'
                : 'El documento fue marcado como pendiente de verificación.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Seguridad
    |--------------------------------------------------------------------------
    */

    private function comprobarPertenencia(
        Persona $persona,
        DocumentoPersona $documento
    ): void {
        $usuario = auth('web')->user();
        abort_unless($usuario?->activo && \App\Services\Seguridad\PermisosSesion::permite($usuario, 'Administrador'), 403);
        abort_unless(
            $documento->persona_id ===
                $persona->id,
            404
        );
    }
}
