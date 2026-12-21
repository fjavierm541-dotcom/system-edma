<?php

namespace App\Services\Campus\Secciones;

use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GestionarSeccionesAulaService
{
    private const TITULO_INICIAL = 'Información general';

    public function crear(AulaVirtual $aula, array $datos): AulaSeccion
    {
        return DB::transaction(function () use ($aula, $datos): AulaSeccion {
            $aulaBloqueada = $this->bloquearAulaEditable($aula);

            if ($this->esTituloInicial($datos['titulo'])) {
                throw ValidationException::withMessages([
                    'titulo' => 'Información general ya forma parte de la estructura base del aula.',
                ]);
            }

            $ultimoOrden = AulaSeccion::query()
                ->where('aula_virtual_id', $aulaBloqueada->id)
                ->lockForUpdate()
                ->max('orden');

            return $aulaBloqueada->secciones()->create([
                'titulo' => $datos['titulo'],
                'descripcion' => $datos['descripcion'] ?? null,
                'orden' => ((int) $ultimoOrden) + 1,
                'estado' => 'borrador',
            ]);
        }, 3);
    }

    public function actualizar(AulaVirtual $aula, AulaSeccion $seccion, array $datos): AulaSeccion
    {
        return DB::transaction(function () use ($aula, $seccion, $datos): AulaSeccion {
            $this->bloquearAulaEditable($aula);
            $seccionBloqueada = $this->bloquearSeccion($aula, $seccion);

            if ($this->esInicial($seccionBloqueada) && $datos['titulo'] !== self::TITULO_INICIAL) {
                throw ValidationException::withMessages([
                    'titulo' => 'La sección Información general conserva su título institucional.',
                ]);
            }

            if (! $this->esInicial($seccionBloqueada) && $this->esTituloInicial($datos['titulo'])) {
                throw ValidationException::withMessages([
                    'titulo' => 'El título Información general está reservado para la sección inicial.',
                ]);
            }

            $seccionBloqueada->update([
                'titulo' => $datos['titulo'],
                'descripcion' => $datos['descripcion'] ?? null,
            ]);

            return $seccionBloqueada->fresh();
        }, 3);
    }

    public function cambiarEstado(AulaVirtual $aula, AulaSeccion $seccion, string $estado): AulaSeccion
    {
        return DB::transaction(function () use ($aula, $seccion, $estado): AulaSeccion {
            $this->bloquearAulaEditable($aula);
            $seccionBloqueada = $this->bloquearSeccion($aula, $seccion);

            if ($this->esInicial($seccionBloqueada) && $estado !== 'publicada') {
                throw ValidationException::withMessages([
                    'estado' => 'La sección Información general debe permanecer publicada.',
                ]);
            }

            $seccionBloqueada->update(['estado' => $estado]);

            return $seccionBloqueada->fresh();
        }, 3);
    }

    /** @param array<int, int> $seccionIds */
    public function reordenar(AulaVirtual $aula, array $seccionIds): void
    {
        DB::transaction(function () use ($aula, $seccionIds): void {
            $this->bloquearAulaEditable($aula);
            $secciones = AulaSeccion::query()
                ->where('aula_virtual_id', $aula->id)
                ->orderBy('orden')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $actuales = $secciones->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $recibidas = collect($seccionIds)->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($actuales !== $recibidas) {
                throw ValidationException::withMessages([
                    'secciones' => 'El orden recibido no corresponde a las secciones actuales del aula.',
                ]);
            }

            $inicial = $secciones->first(fn (AulaSeccion $seccion) => $this->esInicial($seccion));

            if ($inicial && (int) $seccionIds[0] !== (int) $inicial->id) {
                throw ValidationException::withMessages([
                    'secciones' => 'Información general debe permanecer como la primera sección.',
                ]);
            }

            foreach (array_values($seccionIds) as $indice => $seccionId) {
                AulaSeccion::query()->whereKey($seccionId)->update(['orden' => $indice + 1]);
            }
        }, 3);
    }

    public function eliminar(AulaVirtual $aula, AulaSeccion $seccion): void
    {
        DB::transaction(function () use ($aula, $seccion): void {
            $this->bloquearAulaEditable($aula);
            $seccionBloqueada = $this->bloquearSeccion($aula, $seccion);

            if ($this->esInicial($seccionBloqueada)) {
                throw ValidationException::withMessages([
                    'seccion' => 'La sección Información general forma parte de la estructura base del aula y no puede eliminarse.',
                ]);
            }

            if ($seccionBloqueada->contenidos()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'seccion' => 'Esta sección contiene información académica y no puede eliminarse.',
                ]);
            }

            $seccionBloqueada->delete();

            AulaSeccion::query()
                ->where('aula_virtual_id', $aula->id)
                ->orderBy('orden')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->each(fn (AulaSeccion $actual, int $indice) => $actual->update(['orden' => $indice + 1]));
        }, 3);
    }

    private function bloquearAulaEditable(AulaVirtual $aula): AulaVirtual
    {
        $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);

        if (! in_array($aulaBloqueada->estado, ['preparacion', 'activa'], true)) {
            throw ValidationException::withMessages([
                'aula' => 'Las secciones solo pueden administrarse mientras el aula está en preparación o activa.',
            ]);
        }

        return $aulaBloqueada;
    }

    private function bloquearSeccion(AulaVirtual $aula, AulaSeccion $seccion): AulaSeccion
    {
        return AulaSeccion::query()
            ->where('aula_virtual_id', $aula->id)
            ->lockForUpdate()
            ->findOrFail($seccion->id);
    }

    private function esInicial(AulaSeccion $seccion): bool
    {
        return $seccion->titulo === self::TITULO_INICIAL;
    }

    private function esTituloInicial(string $titulo): bool
    {
        return mb_strtolower(trim($titulo)) === mb_strtolower(self::TITULO_INICIAL);
    }
}
