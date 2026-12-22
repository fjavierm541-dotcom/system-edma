<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaArchivo;
use App\Models\AulaEvaluacion;
use App\Models\AulaEvaluacionIntento;
use App\Models\AulaEvaluacionIntentoArchivo;
use App\Models\AulaEvaluacionPregunta;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ArchivoEvaluacionCampusController extends Controller
{
    public function apoyo(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AulaEvaluacionPregunta $aulaPregunta, string $tipo, int $vinculo, AutorizarAulaVirtualService $autorizacion, ResolverActorCampusService $resolver): BinaryFileResponse
    {
        $user = $this->autorizar($request, $aulaVirtual, $aulaEvaluacion);
        abort_unless((int) $aulaPregunta->aula_evaluacion_id === (int) $aulaEvaluacion->id, 404);

        if (! $autorizacion->puedeVerComoDocente($user, $aulaVirtual)) {
            $intento = AulaEvaluacionIntento::query()->where('aula_evaluacion_id', $aulaEvaluacion->id)
                ->whereKey($request->integer('intento'))->firstOrFail();
            $this->autorizarEstudiante($resolver, $user, $aulaVirtual, $intento);
            abort_unless($intento->estado === 'en_curso' && now()->lt($intento->vence_at), 403);
            $snapshot = $intento->preguntas()->where('aula_evaluacion_pregunta_id', $aulaPregunta->id)->firstOrFail();
            abort_unless($aulaEvaluacion->navegacion !== 'secuencial' || $snapshot->orden === $intento->orden_actual, 403);
        }

        if ($tipo === 'pregunta') {
            $archivo = $aulaPregunta->preguntaVersion->archivos()->with('archivo')->findOrFail($vinculo)->archivo;
        } elseif ($tipo === 'estimulo') {
            $estimulo = $aulaPregunta->estimulo;
            abort_unless($estimulo && (int) $estimulo->aula_evaluacion_id === (int) $aulaEvaluacion->id, 404);
            $archivo = $estimulo->archivos()->with('archivo')->findOrFail($vinculo)->archivo;
        } elseif ($tipo === 'opcion') {
            if (isset($snapshot)) {
                abort_unless($snapshot->opciones()->where('aula_pregunta_opcion_id', $vinculo)->exists(), 403);
            }
            $archivo = $aulaPregunta->preguntaVersion->opciones()->whereNotNull('archivo_id')->with('archivo')->findOrFail($vinculo)->archivo;
        } else {
            abort(404);
        }

        return $this->responder($archivo);
    }

    public function evidencia(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AulaEvaluacionIntento $aulaIntento, AulaEvaluacionIntentoArchivo $aulaArchivoIntento, AutorizarAulaVirtualService $autorizacion, ResolverActorCampusService $resolver): BinaryFileResponse
    {
        $user = $this->autorizar($request, $aulaVirtual, $aulaEvaluacion);
        abort_unless((int) $aulaIntento->aula_evaluacion_id === (int) $aulaEvaluacion->id, 404);
        $pregunta = $aulaArchivoIntento->intentoPregunta;
        abort_unless((int) $pregunta->aula_evaluacion_intento_id === (int) $aulaIntento->id, 404);
        if ($autorizacion->puedeVerComoDocente($user, $aulaVirtual)) {
            abort_unless($aulaIntento->estado === 'enviado', 403);
        } else {
            $this->autorizarEstudiante($resolver, $user, $aulaVirtual, $aulaIntento);
            if ($aulaIntento->estado === 'en_curso') {
                abort_unless(now()->lt($aulaIntento->vence_at)
                    && ($aulaEvaluacion->navegacion !== 'secuencial' || $pregunta->orden === $aulaIntento->orden_actual), 403);
            }
        }
        return $this->responder($aulaArchivoIntento->archivo);
    }

    private function autorizar(Request $request, AulaVirtual $aula, AulaEvaluacion $evaluacion): User
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize('view', $aula);
        abort_unless($evaluacion->actividad()->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))->exists(), 404);
        return $user;
    }

    private function autorizarEstudiante(ResolverActorCampusService $resolver, User $user, AulaVirtual $aula, AulaEvaluacionIntento $intento): void
    {
        $estudiante = $resolver->estudiante($user);
        abort_unless($estudiante && Matricula::query()->whereKey($intento->matricula_id)
            ->where('grupo_id', $aula->grupo_id)->where('estudiante_id', $estudiante->id)
            ->whereIn('estado', ['activa', 'finalizada'])->exists(), 403);
    }

    private function responder(AulaArchivo $archivo): BinaryFileResponse
    {
        abort_unless($archivo->estado === 'disponible' && $archivo->disco === 'local', 404);
        $disco = Storage::disk($archivo->disco);
        abort_unless($disco->exists($archivo->ruta_archivo), 404);
        $headers = [
            'Content-Type' => $archivo->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        $inline = in_array($archivo->mime_type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/mp4', 'audio/ogg', 'video/mp4', 'video/webm', 'video/quicktime'], true);
        $respuesta = $inline
            ? response()->file($disco->path($archivo->ruta_archivo), $headers)
            : response()->download($disco->path($archivo->ruta_archivo), $archivo->nombre_original, $headers);
        $respuesta->setPrivate();
        $respuesta->headers->set('Cache-Control', 'private, no-store');
        return $respuesta;
    }
}
