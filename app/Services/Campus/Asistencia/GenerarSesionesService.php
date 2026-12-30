<?php

namespace App\Services\Campus\Asistencia;

use App\Models\AulaSesionClase;
use App\Models\AulaVirtual;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class GenerarSesionesService
{
    public function __construct(private GestionarAsistenciaCampusService $asistencia) {}

    public function confirmar(AulaVirtual $aula, User $actor, array $datos): int
    {
        return DB::transaction(function () use ($aula, $actor, $datos) {
            $actual = AulaVirtual::lockForUpdate()->findOrFail($aula->id);
            $opciones = $this->proponer($actual, $actor, $datos, true);
            $creadas = 0;
            $seleccion = array_unique($datos['sesiones']);
            sort($seleccion);
            $finAnterior = null;
            foreach ($seleccion as $clave) {
                if (! isset($opciones[$clave]) || $opciones[$clave]['existente']) {
                    continue;
                }
                if ($opciones[$clave]['inicio_at'] < $finAnterior) {
                    throw ValidationException::withMessages(['sesiones' => 'Los horarios seleccionados se superponen. Selecciona un solo turno por franja.']);
                }
                $finAnterior = $opciones[$clave]['fin_at'];
                $this->asistencia->crearSesion($actual, $actor, $opciones[$clave]);
                $creadas++;
            }

            return $creadas;
        }, 3);
    }

    public function proponer(AulaVirtual $aula, User $actor, array $datos, bool $bloquear = false): array
    {
        $grupo = $aula->grupo()->when($bloquear, fn ($q) => $q->lockForUpdate())->firstOrFail();
        abort_unless($grupo->estado !== 'cancelado' && $aula->estado === 'activa' && Gate::forUser($actor)->allows('manageSections', $aula), 403);
        $desde = CarbonImmutable::parse($datos['desde']);
        $hasta = CarbonImmutable::parse($datos['hasta']);
        if (! $grupo->fecha_inicio || ! $grupo->fecha_fin || $desde->lt($grupo->fecha_inicio) || $hasta->gt($grupo->fecha_fin)) {
            throw ValidationException::withMessages(['desde' => 'Selecciona fechas dentro del período del grupo.']);
        }

        $ocupadas = AulaSesionClase::where('aula_virtual_id', $aula->id)
            ->where('inicio_at', '<', $hasta->addDay())->where('fin_at', '>', $desde)
            ->when($bloquear, fn ($q) => $q->lockForUpdate())->get();
        $horarios = $grupo->horarios()->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->with(['horario' => fn ($q) => $q->where('activo', true)->when($bloquear, fn ($q) => $q->lockForUpdate())])
            ->get()->groupBy(fn ($turno) => str($turno->dia_semana)->lower()->ascii()->toString());
        $opciones = [];
        for ($dia = $desde; $dia <= $hasta; $dia = $dia->addDay()) {
            foreach ($horarios->get(str($dia->locale('es')->dayName)->ascii()->toString(), []) as $turno) {
                $horario = $turno->horario;
                if (! $horario) {
                    continue;
                }
                $zona = $horario->zona_horaria ?: config('app.timezone');
                if (! in_array($zona, timezone_identifiers_list(), true)) {
                    throw ValidationException::withMessages(['desde' => 'Solicita verificar la zona horaria del horario asignado.']);
                }
                $inicio = CarbonImmutable::parse($dia->toDateString().' '.$horario->hora_inicio, $zona)->setTimezone(config('app.timezone'));
                $fin = CarbonImmutable::parse($dia->toDateString().' '.$horario->hora_fin, $zona)->setTimezone(config('app.timezone'));
                if ($inicio < $desde || $fin > $hasta->endOfDay() || $fin <= $inicio) {
                    continue;
                }
                $clave = $inicio->format('YmdHis').'-'.$fin->format('YmdHis');
                $opciones[$clave] = [
                    'inicio_at' => $inicio->toDateTimeString(),
                    'fin_at' => $fin->toDateTimeString(),
                    'existente' => $ocupadas->contains(fn ($s) => $s->inicio_at < $fin && $s->fin_at > $inicio),
                ];
            }
        }
        ksort($opciones);

        return $opciones;
    }
}
