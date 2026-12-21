<?php

namespace App\Services\Campus\Aulas;

use App\Models\AulaVirtual;
use App\Models\Grupo;
use Illuminate\Support\Facades\DB;

class CrearAulaVirtualService
{
    public function __construct(
        private readonly GestionarCicloVidaAulaService $cicloVida
    ) {
    }

    public function ejecutar(Grupo $grupo, bool $creacionAnticipada = false): ?AulaVirtual
    {
        return DB::transaction(function () use ($grupo, $creacionAnticipada): ?AulaVirtual {
            $grupoBloqueado = Grupo::query()
                ->with('periodoAcademico')
                ->lockForUpdate()
                ->find($grupo->getKey());

            if (! $grupoBloqueado || $grupoBloqueado->estado === 'cancelado') {
                return null;
            }

            $existente = AulaVirtual::query()
                ->where('grupo_id', $grupoBloqueado->id)
                ->lockForUpdate()
                ->first();

            if ($existente) {
                $this->asegurarSeccionInicial($existente);

                return $this->cicloVida->actualizarBloqueada($existente, $grupoBloqueado);
            }

            if (! $creacionAnticipada && ! $this->grupoHabilitado($grupoBloqueado)) {
                return null;
            }

            $aula = AulaVirtual::query()->create([
                'grupo_id' => $grupoBloqueado->id,
                'estado' => 'preparacion',
            ]);

            $aula->secciones()->create([
                'titulo' => 'Información general',
                'orden' => 1,
                'estado' => 'publicada',
            ]);

            return $this->cicloVida->actualizarBloqueada($aula, $grupoBloqueado);
        }, 3);
    }

    private function asegurarSeccionInicial(AulaVirtual $aula): void
    {
        if ($aula->secciones()->where('titulo', 'Información general')->exists()) {
            return;
        }

        $aula->secciones()->create([
            'titulo' => 'Información general',
            'orden' => 1,
            'estado' => 'publicada',
        ]);
    }

    private function grupoHabilitado(Grupo $grupo): bool
    {
        $finMatricula = $grupo->periodoAcademico?->fecha_fin_matricula;

        if (! $finMatricula || ! now()->startOfDay()->gt($finMatricula->copy()->startOfDay())) {
            return false;
        }

        return $grupo->matriculas()
            ->where('estado', 'activa')
            ->exists();
    }
}
