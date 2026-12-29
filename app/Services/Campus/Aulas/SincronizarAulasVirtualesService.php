<?php

namespace App\Services\Campus\Aulas;

use App\Models\AulaVirtual;
use App\Models\Grupo;

class SincronizarAulasVirtualesService
{
    public function __construct(
        private readonly CrearAulaVirtualService $crear,
        private readonly GestionarCicloVidaAulaService $cicloVida
    ) {
    }

    /**
     * @param  array<int, int>|null  $grupoIds
     * @return array{creadas: int, actualizadas: int}
     */
    public function ejecutar(?array $grupoIds = null): array
    {
        $creadas = 0;
        $actualizadas = 0;

        $consulta = Grupo::query()
            ->where(fn ($query) => $query->preparacionDocenteCampus()->orWhere(fn ($query) => $query->matriculaHabilitadaCampus()));

        if ($grupoIds !== null) {
            $consulta->whereKey($grupoIds);
        }

        $consulta->orderBy('id')->each(function (Grupo $grupo) use (&$creadas, &$actualizadas): void {
            $existente = AulaVirtual::query()->where('grupo_id', $grupo->id)->first();
            $aula = $this->crear->ejecutar($grupo);

            if ($aula && ! $existente) {
                $creadas++;
            } elseif ($aula && $existente->estado !== $aula->estado) {
                $actualizadas++;
            }
        });

        $aulas = AulaVirtual::query()->whereHas('grupo');

        if ($grupoIds !== null) {
            $aulas->whereIn('grupo_id', $grupoIds);
        }

        $aulas->orderBy('id')->each(function (AulaVirtual $aula) use (&$actualizadas): void {
            $estadoAnterior = $aula->estado;
            $actualizada = $this->cicloVida->ejecutar($aula);

            if ($actualizada->estado !== $estadoAnterior) {
                $actualizadas++;
            }
        });

        return compact('creadas', 'actualizadas');
    }
}
