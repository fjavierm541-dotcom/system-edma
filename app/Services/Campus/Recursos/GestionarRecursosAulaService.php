<?php

namespace App\Services\Campus\Recursos;

use App\Models\AulaAnuncio;
use App\Models\AulaContenido;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Models\User;
use App\Services\Campus\Archivos\GestionarArchivoPrivadoCampusService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class GestionarRecursosAulaService
{
    public function __construct(
        private readonly GestionarArchivoPrivadoCampusService $archivos
    ) {}

    public function guardarMaterial(
        AulaVirtual $aula,
        AulaSeccion $seccion,
        User $usuario,
        array $datos,
        ?UploadedFile $archivo = null,
        ?AulaContenido $contenido = null
    ): AulaContenido {
        $this->asegurarAulaEditable($aula);
        abort_unless((int) $seccion->aula_virtual_id === (int) $aula->id, 404);

        $archivoNuevo = null;
        if (in_array($datos['tipo_recurso'], ['documento', 'imagen', 'audio', 'video'], true)) {
            if (! $archivo && ! $contenido?->material?->archivo_id) {
                throw ValidationException::withMessages(['archivo' => 'Selecciona el archivo del material.']);
            }

            if (
                ! $archivo
                && $contenido?->material?->tipo_recurso !== $datos['tipo_recurso']
            ) {
                throw ValidationException::withMessages([
                    'archivo' => 'Selecciona un archivo nuevo al cambiar el tipo de recurso.',
                ]);
            }

            if ($archivo) {
                $archivoNuevo = $this->archivos->guardar($archivo, $datos['tipo_recurso'], $aula, $usuario, 'materiales');
            }
        }

        try {
            return DB::transaction(function () use ($aula, $seccion, $usuario, $datos, $contenido, $archivoNuevo): AulaContenido {
                $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
                $this->asegurarAulaEditable($aulaBloqueada);
                $seccionBloqueada = AulaSeccion::query()
                    ->where('aula_virtual_id', $aula->id)
                    ->lockForUpdate()
                    ->findOrFail($seccion->id);

                if ($contenido) {
                    $contenidoBloqueado = AulaContenido::query()
                        ->where('aula_seccion_id', $seccionBloqueada->id)
                        ->where('tipo', 'material')
                        ->lockForUpdate()
                        ->findOrFail($contenido->id);
                } else {
                    $ultimoOrden = AulaContenido::query()
                        ->where('aula_seccion_id', $seccionBloqueada->id)
                        ->lockForUpdate()
                        ->max('orden');
                    $contenidoBloqueado = AulaContenido::query()->create([
                        'aula_seccion_id' => $seccionBloqueada->id,
                        'tipo' => 'material',
                        'titulo' => $datos['titulo'],
                        'descripcion' => $datos['descripcion'] ?? null,
                        'orden' => ((int) $ultimoOrden) + 1,
                        'estado' => 'borrador',
                        'creado_por' => $usuario->id,
                    ]);
                }

                $contenidoBloqueado->update([
                    'titulo' => $datos['titulo'],
                    'descripcion' => $datos['descripcion'] ?? null,
                ]);

                $material = $contenidoBloqueado->material()->firstOrNew();
                $material->tipo_recurso = $datos['tipo_recurso'];
                $material->archivo_id = in_array($datos['tipo_recurso'], ['documento', 'imagen', 'audio', 'video'], true)
                    ? ($archivoNuevo?->id ?? $material->archivo_id)
                    : null;
                $material->url_externa = $datos['tipo_recurso'] === 'enlace' ? $datos['url_externa'] : null;
                $material->contenido_texto = $datos['tipo_recurso'] === 'texto' ? $datos['contenido_texto'] : null;
                $material->save();

                return $contenidoBloqueado->fresh(['material.archivo']);
            }, 3);
        } catch (Throwable $exception) {
            if ($archivoNuevo) {
                $this->archivos->eliminarSiHuerfano($archivoNuevo);
            }
            throw $exception;
        }
    }

    public function cambiarEstadoMaterial(AulaVirtual $aula, AulaContenido $contenido, string $estado): void
    {
        DB::transaction(function () use ($aula, $contenido, $estado): void {
            $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
            $this->asegurarAulaEditable($aulaBloqueada);
            $contenidoBloqueado = AulaContenido::query()
                ->whereHas('seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
                ->where('tipo', 'material')
                ->lockForUpdate()
                ->findOrFail($contenido->id);

            $material = $contenidoBloqueado->material()->with('archivo')->firstOrFail();
            if ($estado === 'publicado' && $material->archivo_id && $material->archivo?->estado !== 'disponible') {
                throw ValidationException::withMessages(['material' => 'El archivo todavía no está disponible.']);
            }

            $contenidoBloqueado->update([
                'estado' => $estado,
                'publicado_at' => $estado === 'publicado' ? now() : null,
            ]);
        }, 3);
    }

    public function guardarAnuncio(
        AulaVirtual $aula,
        User $usuario,
        array $datos,
        ?AulaAnuncio $anuncio = null
    ): AulaAnuncio {
        return DB::transaction(function () use ($aula, $usuario, $datos, $anuncio): AulaAnuncio {
            $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
            $this->asegurarAulaEditable($aulaBloqueada);

            $anuncioBloqueado = $anuncio
                ? AulaAnuncio::query()->where('aula_virtual_id', $aula->id)->lockForUpdate()->findOrFail($anuncio->id)
                : new AulaAnuncio(['aula_virtual_id' => $aula->id, 'creado_por' => $usuario->id, 'estado' => 'borrador']);

            $anuncioBloqueado->fill([
                'titulo' => $datos['titulo'],
                'contenido' => $datos['contenido'],
                'fijado' => (bool) ($datos['fijado'] ?? false),
            ])->save();

            return $anuncioBloqueado->fresh();
        }, 3);
    }

    public function cambiarEstadoAnuncio(AulaVirtual $aula, AulaAnuncio $anuncio, string $estado, User $usuario): void
    {
        DB::transaction(function () use ($aula, $anuncio, $estado, $usuario): void {
            $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
            $this->asegurarAulaEditable($aulaBloqueada);
            $anuncioBloqueado = AulaAnuncio::query()
                ->where('aula_virtual_id', $aula->id)
                ->lockForUpdate()
                ->findOrFail($anuncio->id);

            $anuncioBloqueado->update([
                'estado' => $estado,
                'publicado_por' => $estado === 'publicado' ? $usuario->id : null,
                'publicar_at' => null,
                'publicado_at' => $estado === 'publicado' ? now() : null,
            ]);
        }, 3);
    }

    private function asegurarAulaEditable(AulaVirtual $aula): void
    {
        if (! in_array($aula->estado, ['preparacion', 'activa'], true)) {
            throw ValidationException::withMessages([
                'aula' => 'El contenido solo puede modificarse mientras el aula está en preparación o activa.',
            ]);
        }
    }
}
