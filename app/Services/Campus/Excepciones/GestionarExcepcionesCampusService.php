<?php

namespace App\Services\Campus\Excepciones;

use App\Models\AulaEvaluacion;
use App\Models\AulaTarea;
use App\Models\AulaTareaEntrega;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GestionarExcepcionesCampusService
{
    public function guardar(AulaVirtual $aula, AulaTarea|AulaEvaluacion $actividad, int $matriculaId, User $actor, array $datos, ?int $excepcionId): void
    {
        DB::transaction(function () use ($aula, $actividad, $matriculaId, $actor, $datos, $excepcionId): void {
            [$aula, $actividad, $matricula] = $this->bloquearContexto($aula, $actividad, $matriculaId, $actor);
            $relacion = $this->relacion($actividad, $matricula, true);
            $anterior = $excepcionId ? $relacion->whereKey($excepcionId)->whereNull('revocado_at')->lockForUpdate()->firstOrFail() : null;
            $campos = $this->validarBeneficio($aula, $actividad, $datos);

            if ($anterior) {
                $anterior->update(['revocado_por' => $actor->id, 'revocado_at' => now(), 'motivo_revocacion' => 'Sustituida: '.$datos['motivo']]);
            }
            $this->relacion($actividad, $matricula, true)->create($campos + [
                'motivo' => $datos['motivo'],
                'autorizado_por' => $actor->id,
                'autorizado_at' => now(),
            ] + ($actividad instanceof AulaEvaluacion ? ['matricula_id' => $matricula->id] : []));
        }, 3);
    }

    public function revocar(AulaVirtual $aula, AulaTarea|AulaEvaluacion $actividad, int $matriculaId, User $actor, int $excepcionId, string $motivo): void
    {
        DB::transaction(function () use ($aula, $actividad, $matriculaId, $actor, $excepcionId, $motivo): void {
            [, $actividad, $matricula] = $this->bloquearContexto($aula, $actividad, $matriculaId, $actor);
            $relacion = $this->relacion($actividad, $matricula, false);
            abort_unless($relacion, 404);
            $excepcion = $relacion->whereKey($excepcionId)->whereNull('revocado_at')->lockForUpdate()->firstOrFail();
            $excepcion->update(['revocado_por' => $actor->id, 'revocado_at' => now(), 'motivo_revocacion' => $motivo]);
        }, 3);
    }

    private function bloquearContexto(AulaVirtual $aula, AulaTarea|AulaEvaluacion $actividad, int $matriculaId, User $actor): array
    {
        $aula = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
        Gate::forUser($actor)->authorize('manageSections', $aula);
        abort_unless(in_array($aula->estado, ['preparacion', 'activa'], true), 403);
        $actividad = $actividad->newQuery()->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
            ->lockForUpdate()->findOrFail($actividad->id);
        $matricula = Matricula::query()->where('grupo_id', $aula->grupo_id)->whereIn('estado', ['activa', 'finalizada'])
            ->lockForUpdate()->findOrFail($matriculaId);
        return [$aula, $actividad, $matricula];
    }

    private function relacion(AulaTarea|AulaEvaluacion $actividad, Matricula $matricula, bool $crear)
    {
        if ($actividad instanceof AulaEvaluacion) {
            return $actividad->excepciones()->where('matricula_id', $matricula->id);
        }
        $entrega = $actividad->entregas()->where('matricula_id', $matricula->id)->first();
        if (! $entrega && $crear) {
            $entrega = AulaTareaEntrega::query()->create(['aula_tarea_id' => $actividad->id, 'matricula_id' => $matricula->id]);
        }
        if ($entrega) {
            $entrega = AulaTareaEntrega::query()->lockForUpdate()->findOrFail($entrega->id);
        }
        return $entrega?->excepciones();
    }

    private function validarBeneficio(AulaVirtual $aula, AulaTarea|AulaEvaluacion $actividad, array $datos): array
    {
        $extra = (int) ($datos['intentos_adicionales'] ?? 0);
        if ($extra && $actividad->intentos_maximos === null) {
            throw ValidationException::withMessages(['intentos_adicionales' => 'La actividad ya tiene intentos ilimitados.']);
        }
        $cierre = $this->fecha($datos['cierre_autorizado'] ?? null);
        $tope = CondicionesIndividualesCampusService::limiteAula($aula);
        if ($cierre && ($cierre->lte(now()) || ($tope && $cierre->gt($tope)))) {
            throw ValidationException::withMessages(['cierre_autorizado' => 'El cierre autorizado debe ser futuro y quedar dentro del aula.']);
        }
        if ($actividad instanceof AulaEvaluacion) {
            $minutos = (int) ($datos['minutos_adicionales'] ?? 0);
            $desde = $this->fecha($datos['disponible_desde_autorizado'] ?? null);
            $inicioAula = $aula->grupoHistorico?->fecha_inicio?->copy()->startOfDay();
            if ($minutos && $actividad->duracion_minutos === null) {
                throw ValidationException::withMessages(['minutos_adicionales' => 'La evaluación no tiene temporizador configurado.']);
            }
            if ($desde && (! $actividad->disponible_desde || $desde->gte($actividad->disponible_desde) || ($inicioAula && $desde->lt($inicioAula)))) {
                throw ValidationException::withMessages(['disponible_desde_autorizado' => 'La apertura debe anticipar la disponibilidad general dentro de las fechas del aula.']);
            }
            if ($cierre && (! $actividad->cierre_at || $cierre->lte($actividad->cierre_at))) {
                throw ValidationException::withMessages(['cierre_autorizado' => 'El cierre debe ampliar el plazo general.']);
            }
            if ($desde && $cierre && $desde->gte($cierre)) {
                throw ValidationException::withMessages(['cierre_autorizado' => 'El cierre debe ser posterior a la apertura.']);
            }
            if ($actividad->mostrar_respuestas_correctas && $actividad->intentos()->where('estado', 'enviado')->exists()) {
                throw ValidationException::withMessages(['excepcion' => 'Crea una evaluación de reposición si pudieron divulgarse las respuestas correctas.']);
            }
            if (! ($extra || $minutos || $desde || $cierre)) {
                throw ValidationException::withMessages(['excepcion' => 'Indica al menos un beneficio individual.']);
            }
            return ['intentos_adicionales' => $extra, 'minutos_adicionales' => $minutos,
                'disponible_desde_autorizado' => $desde, 'cierre_autorizado' => $cierre];
        }
        $limite = $this->fecha($datos['fecha_limite_autorizada'] ?? null);
        $reenvio = (bool) ($datos['autoriza_reenvio'] ?? false);
        $general = CondicionesIndividualesCampusService::tarea($actividad, [], $aula);
        if ($limite && (! $actividad->fecha_limite || $limite->lte($actividad->fecha_limite) || $limite->lte(now()) || ($tope && $limite->gt($tope)))) {
            throw ValidationException::withMessages(['fecha_limite_autorizada' => 'La fecha límite debe ampliar el plazo general y quedar dentro del aula.']);
        }
        if ($cierre && (! $general['cierre'] || $cierre->lte($general['cierre']) || ($limite && $cierre->lt($limite)))) {
            throw ValidationException::withMessages(['cierre_autorizado' => 'El cierre debe ampliar el plazo general y ser igual o posterior a la fecha límite autorizada.']);
        }
        if ($reenvio && $actividad->permite_reenvio) {
            throw ValidationException::withMessages(['autoriza_reenvio' => 'La tarea ya admite reenvíos voluntarios.']);
        }
        if (! ($extra || $reenvio || $limite || $cierre)) {
            throw ValidationException::withMessages(['excepcion' => 'Indica al menos un beneficio individual.']);
        }
        return ['intentos_adicionales' => $extra, 'autoriza_reenvio' => $reenvio,
            'fecha_limite_autorizada' => $limite, 'cierre_autorizado' => $cierre];
    }

    private function fecha(?string $valor): ?Carbon
    {
        return $valor === null ? null : Carbon::parse($valor, config('app.timezone'))->timezone(config('app.timezone'));
    }
}
