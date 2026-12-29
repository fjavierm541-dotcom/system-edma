<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaVirtual;
use App\Services\Campus\Aulas\GestionarPortadaAulaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;

class PortadaAulaCampusController extends Controller
{
    public function update(Request $request, AulaVirtual $aulaVirtual, GestionarPortadaAulaService $servicio): RedirectResponse
    {
        $actor = $request->user('campus');
        Gate::forUser($actor)->authorize('manageSections', $aulaVirtual);
        $datos = $request->validateWithBag('portada', [
            'seleccion' => ['required', 'string', Rule::in($servicio->opciones())],
            'imagen' => ['nullable', 'file', 'max:3072'],
            'portada_archivo_id' => ['prohibited'],
        ]);
        try {
            $servicio->guardar($aulaVirtual, $actor, $datos['seleccion'], $request->file('imagen'));
        } catch (ValidationException $exception) {
            throw $exception->errorBag('portada');
        }

        return back()->with('success', 'La apariencia del aula fue actualizada.');
    }

    public function archivo(Request $request, AulaVirtual $aulaVirtual, int $archivo, GestionarPortadaAulaService $servicio): BinaryFileResponse
    {
        Gate::forUser($request->user('campus'))->authorize('view', $aulaVirtual);
        $portada = $servicio->archivoDisponible($aulaVirtual);
        abort_unless($portada && $portada->id === $archivo, 404);

        try {
            $respuesta = response()->file(Storage::disk('local')->path($portada->ruta_archivo), [
                'Content-Type' => $portada->mime_type,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (FileNotFoundException $exception) {
            abort(404);
        }
        $respuesta->headers->set('Cache-Control', 'private, no-store');

        return $respuesta;
    }
}
