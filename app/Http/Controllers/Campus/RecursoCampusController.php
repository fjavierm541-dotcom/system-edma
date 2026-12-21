<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaAnuncio;
use App\Models\AulaContenido;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Recursos\GestionarRecursosAulaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecursoCampusController extends Controller
{
    public function storeMaterial(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaSeccion $aulaSeccion,
        GestionarRecursosAulaService $servicio
    ): RedirectResponse {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $datos = $this->validarMaterial($request);
        $servicio->guardarMaterial($aulaVirtual, $aulaSeccion, $user, $datos, $request->file('archivo'));

        return back()->with('success', 'El material fue creado como borrador.');
    }

    public function updateMaterial(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaSeccion $aulaSeccion,
        AulaContenido $aulaContenido,
        GestionarRecursosAulaService $servicio
    ): RedirectResponse {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $this->asegurarContenido($aulaVirtual, $aulaSeccion, $aulaContenido);
        $datos = $this->validarMaterial($request);
        $servicio->guardarMaterial(
            $aulaVirtual,
            $aulaSeccion,
            $user,
            $datos,
            $request->file('archivo'),
            $aulaContenido
        );

        return back()->with('success', 'El material fue actualizado.');
    }

    public function estadoMaterial(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaContenido $aulaContenido,
        GestionarRecursosAulaService $servicio
    ): RedirectResponse {
        $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate(['estado' => ['required', Rule::in(['borrador', 'publicado'])]]);
        $servicio->cambiarEstadoMaterial($aulaVirtual, $aulaContenido, $datos['estado']);

        return back()->with('success', 'La visibilidad del material fue actualizada.');
    }

    public function descargarMaterial(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaContenido $aulaContenido,
        AutorizarAulaVirtualService $autorizacion
    ): StreamedResponse {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize('view', $aulaVirtual);

        $aulaContenido->loadMissing(['seccion', 'material.archivo']);
        abort_unless(
            $aulaContenido->tipo === 'material'
            && (int) $aulaContenido->seccion?->aula_virtual_id === (int) $aulaVirtual->id,
            404
        );

        if (! $autorizacion->puedeVerComoDocente($user, $aulaVirtual)) {
            abort_unless(
                $aulaContenido->estado === 'publicado'
                && $aulaContenido->seccion?->estado === 'publicada',
                403
            );
        }

        $archivo = $aulaContenido->material?->archivo;
        abort_unless($archivo?->estado === 'disponible', 404);
        abort_unless(Storage::disk($archivo->disco)->exists($archivo->ruta_archivo), 404);

        return Storage::disk($archivo->disco)->download(
            $archivo->ruta_archivo,
            $archivo->nombre_original,
            ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']
        );
    }

    public function storeAnuncio(
        Request $request,
        AulaVirtual $aulaVirtual,
        GestionarRecursosAulaService $servicio
    ): RedirectResponse {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $servicio->guardarAnuncio($aulaVirtual, $user, $this->validarAnuncio($request));

        return back()->with('success', 'El anuncio fue creado como borrador.');
    }

    public function updateAnuncio(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaAnuncio $aulaAnuncio,
        GestionarRecursosAulaService $servicio
    ): RedirectResponse {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        abort_unless((int) $aulaAnuncio->aula_virtual_id === (int) $aulaVirtual->id, 404);
        $servicio->guardarAnuncio($aulaVirtual, $user, $this->validarAnuncio($request), $aulaAnuncio);

        return back()->with('success', 'El anuncio fue actualizado.');
    }

    public function estadoAnuncio(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaAnuncio $aulaAnuncio,
        GestionarRecursosAulaService $servicio
    ): RedirectResponse {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        abort_unless((int) $aulaAnuncio->aula_virtual_id === (int) $aulaVirtual->id, 404);
        $datos = $request->validate(['estado' => ['required', Rule::in(['borrador', 'publicado'])]]);
        $servicio->cambiarEstadoAnuncio($aulaVirtual, $aulaAnuncio, $datos['estado'], $user);

        return back()->with('success', 'La visibilidad del anuncio fue actualizada.');
    }

    private function autorizarGestion(Request $request, AulaVirtual $aulaVirtual): \App\Models\User
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize('manageSections', $aulaVirtual);

        return $user;
    }

    private function validarMaterial(Request $request): array
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'descripcion' => ['nullable', 'string', 'max:16000'],
            'tipo_recurso' => ['required', Rule::in(['documento', 'imagen', 'audio', 'video', 'enlace', 'texto'])],
            'archivo' => ['nullable', 'file', 'max:51200'],
            'url_externa' => ['nullable', 'url:http,https', 'max:2048'],
            'contenido_texto' => ['nullable', 'string', 'max:16000'],
        ]);

        if ($datos['tipo_recurso'] === 'enlace' && blank($datos['url_externa'] ?? null)) {
            throw ValidationException::withMessages(['url_externa' => 'Ingresa un enlace HTTP o HTTPS válido.']);
        }
        if ($datos['tipo_recurso'] === 'texto' && blank($datos['contenido_texto'] ?? null)) {
            throw ValidationException::withMessages(['contenido_texto' => 'Ingresa el contenido del material.']);
        }

        return $datos;
    }

    private function validarAnuncio(Request $request): array
    {
        return $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'contenido' => ['required', 'string', 'max:32000'],
            'fijado' => ['nullable', 'boolean'],
        ]);
    }

    private function asegurarContenido(
        AulaVirtual $aula,
        AulaSeccion $seccion,
        AulaContenido $contenido
    ): void {
        abort_unless(
            (int) $seccion->aula_virtual_id === (int) $aula->id
            && (int) $contenido->aula_seccion_id === (int) $seccion->id
            && $contenido->tipo === 'material',
            404
        );
    }
}
