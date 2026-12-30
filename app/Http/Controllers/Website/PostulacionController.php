<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\PostulacionRequest;
use App\Models\Pais;
use App\Models\PostulacionLaboral;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PostulacionController extends Controller
{
    public function create()
    {
        return view('website.talento', ['paises' => Pais::activos()->ordenados()->get()]);
    }

    public function store(PostulacionRequest $request)
    {
        $file = $request->file('cv');
        $path = Str::uuid().'.pdf';
        $postulacion = new PostulacionLaboral();
        $postulacion->fill($request->safe()->only($postulacion->getFillable()));
        $postulacion->telefono = $request->telefonoInternacional();
        $postulacion->cv_disco = 'talento';
        $postulacion->cv_ruta_archivo = $path;
        $postulacion->cv_nombre_original = $file->getClientOriginalName();
        $postulacion->cv_mime_type = $file->getMimeType();
        $postulacion->cv_tamano_bytes = $file->getSize();
        $postulacion->consentimiento_aceptado = true;
        $postulacion->consentimiento_aceptado_at = now();
        $postulacion->version_consentimiento = '2026-12-28';

        $writing = false;
        try {
            DB::transaction(function () use ($postulacion, $file, $path, &$writing) {
                // El índice único decide también los envíos simultáneos, antes de guardar el PDF.
                $postulacion->saveOrFail();
                $writing = true;
                if (!Storage::disk('talento')->putFileAs('', $file, $path, 'private')) {
                    throw new \RuntimeException('No se pudo guardar el CV.');
                }
            });
        } catch (Throwable $e) {
            if ($writing) {
                Storage::disk('talento')->delete($path);
            }
            if (!($e instanceof QueryException && ($e->errorInfo[1] ?? null) === 1062
                && str_contains($e->errorInfo[2] ?? '', 'uq_pl_documento'))) {
                logger()->error('Fallo al registrar una postulación', ['tipo' => get_class($e), 'codigo' => $e->getCode()]);
                return redirect()->route('website.talento.create')->withInput($request->except('cv', '_token'))
                    ->withErrors(['cv' => 'No pudimos guardar tu perfil. Vuelve a adjuntar el PDF e inténtalo de nuevo.']);
            }
        }

        return redirect()->route('website.talento.confirmacion')->with('perfil_recibido', true);
    }

    public function confirmacion()
    {
        return session('perfil_recibido') ? view('website.talento-confirmacion') : redirect()->route('website.jobs');
    }
}
