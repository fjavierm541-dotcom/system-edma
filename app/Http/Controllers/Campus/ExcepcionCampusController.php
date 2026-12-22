<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaEvaluacion;
use App\Models\AulaTarea;
use App\Models\AulaVirtual;
use App\Services\Campus\Excepciones\GestionarExcepcionesCampusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ExcepcionCampusController extends Controller
{
    public function guardarTarea(Request $request, AulaVirtual $aulaVirtual, AulaTarea $aulaTarea, GestionarExcepcionesCampusService $servicio): RedirectResponse
    {
        return $this->guardar($request, $aulaVirtual, $aulaTarea, $servicio);
    }

    public function guardarEvaluacion(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, GestionarExcepcionesCampusService $servicio): RedirectResponse
    {
        return $this->guardar($request, $aulaVirtual, $aulaEvaluacion, $servicio);
    }

    public function revocarTarea(Request $request, AulaVirtual $aulaVirtual, AulaTarea $aulaTarea, int $excepcion, GestionarExcepcionesCampusService $servicio): RedirectResponse
    {
        return $this->revocar($request, $aulaVirtual, $aulaTarea, $excepcion, $servicio);
    }

    public function revocarEvaluacion(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, int $excepcion, GestionarExcepcionesCampusService $servicio): RedirectResponse
    {
        return $this->revocar($request, $aulaVirtual, $aulaEvaluacion, $excepcion, $servicio);
    }

    private function guardar(Request $request, AulaVirtual $aula, AulaTarea|AulaEvaluacion $actividad, GestionarExcepcionesCampusService $servicio): RedirectResponse
    {
        $actor = $request->user('campus');
        Gate::forUser($actor)->authorize('manageSections', $aula);
        $reglas = [
            'matricula_id' => ['required', 'integer', 'min:1'], 'excepcion_id' => ['nullable', 'integer', 'min:1'],
            'intentos_adicionales' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'cierre_autorizado' => ['nullable', 'date'], 'motivo' => ['required', 'string', 'max:2000'],
        ];
        if ($actividad instanceof AulaEvaluacion) {
            $reglas += ['minutos_adicionales' => ['nullable', 'integer', 'min:0', 'max:65535'], 'disponible_desde_autorizado' => ['nullable', 'date']];
        } else {
            $reglas += ['autoriza_reenvio' => ['nullable', 'boolean'], 'fecha_limite_autorizada' => ['nullable', 'date']];
        }
        $datos = $request->validate($reglas);
        $servicio->guardar($aula, $actividad, (int) $datos['matricula_id'], $actor, $datos, isset($datos['excepcion_id']) ? (int) $datos['excepcion_id'] : null);
        return $this->volver($aula, $actividad, (int) $datos['matricula_id'])->with('success', 'La excepción individual fue autorizada.');
    }

    private function revocar(Request $request, AulaVirtual $aula, AulaTarea|AulaEvaluacion $actividad, int $excepcion, GestionarExcepcionesCampusService $servicio): RedirectResponse
    {
        $actor = $request->user('campus');
        Gate::forUser($actor)->authorize('manageSections', $aula);
        $datos = $request->validate(['matricula_id' => ['required', 'integer', 'min:1'], 'motivo' => ['required', 'string', 'max:2000']]);
        $servicio->revocar($aula, $actividad, (int) $datos['matricula_id'], $actor, $excepcion, $datos['motivo']);
        return $this->volver($aula, $actividad, (int) $datos['matricula_id'])->with('success', 'La excepción fue retirada para futuras entregas o intentos.');
    }

    private function volver(AulaVirtual $aula, AulaTarea|AulaEvaluacion $actividad, int $matricula): RedirectResponse
    {
        $ruta = $actividad instanceof AulaEvaluacion ? 'campus.aulas.evaluaciones.show' : 'campus.aulas.tareas.show';
        return redirect()->to(route($ruta, [$aula, $actividad, 'matricula_excepcion' => $matricula]).'#excepciones-individuales');
    }
}
