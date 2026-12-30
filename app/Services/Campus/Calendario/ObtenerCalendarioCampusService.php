<?php

namespace App\Services\Campus\Calendario;

use App\Models\User;
use App\Services\Campus\Asignaciones\ObtenerAsignacionesCampusService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ObtenerCalendarioCampusService
{
    public function __construct(private readonly ObtenerAsignacionesCampusService $asignaciones) {}

    public function ejecutar(User $user, CarbonInterface $mes, ?int $aulaId, ?string $tipo): array
    {
        $contexto = $this->asignaciones->ejecutar($user, $aulaId, $tipo);
        $inicio = $mes->copy()->startOfMonth();
        $fin = $mes->copy()->endOfMonth();
        $eventos = $this->eventos($contexto['asignaciones']);

        return [
            'aulas' => $contexto['aulas'],
            'eventos' => $eventos,
            'eventos_mes' => $eventos->filter(fn ($evento) => $evento['fecha']->betweenIncluded($inicio, $fin))->values(),
            'proximos' => $this->proximos($eventos)->take(10),
            'es_docente' => $contexto['es_docente'],
        ];
    }

    public function proximos(Collection $eventos): Collection
    {
        $ahora = now();
        $hasta = $ahora->copy()->addDays(60);

        return $eventos->filter(fn ($evento) => $evento['fecha']->betweenIncluded($ahora, $hasta))->values();
    }

    public function eventos(Collection $asignaciones): Collection
    {
        $eventos = collect();
        foreach ($asignaciones as $item) {
            if (! in_array($item['categoria'], ['tarea', 'examen', 'quiz'], true)) {
                continue;
            }
            $fechas = $item['fechas_adicionales'];
            if ($item['fecha']) {
                $fechas[$item['tipo_etiqueta']] = $item['fecha'];
            }
            foreach ($fechas as $etiqueta => $fecha) {
                $eventos->push([
                    'tipo' => $item['tipo'],
                    'tipo_etiqueta' => $etiqueta,
                    'aula' => $item['aula'],
                    'aula_id' => $item['aula_id'],
                    'titulo' => ($etiqueta === $item['tipo_etiqueta'] ? '' : $etiqueta.': ').$item['titulo'],
                    'fecha' => $fecha->copy()->timezone(config('app.timezone')),
                    'url' => $item['url'],
                ]);
            }
        }

        return $eventos->sortBy('fecha')->values();
    }
}
