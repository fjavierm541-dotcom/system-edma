<?php

namespace App\Services\Campus\Aulas;

use App\Models\AulaArchivo;
use App\Models\AulaVirtual;
use App\Models\Grupo;
use App\Models\User;
use App\Services\Campus\Archivos\GestionarArchivoPrivadoCampusService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class GestionarPortadaAulaService
{
    public const PORTADAS = [
        'ingles_ninos' => ['nombre' => 'Inglés para niños', 'ruta' => 'images/website/program-kids.jpg'],
        'ingles_adultos' => ['nombre' => 'Inglés para jóvenes y adultos', 'ruta' => 'images/website/program-adults.jpg'],
        'comunidad_edma' => ['nombre' => 'Comunidad EDMA', 'ruta' => 'images/website/hero-students.jpg'],
        'aprendizaje' => ['nombre' => 'Aprendizaje en clase', 'ruta' => 'images/website/methodology-class.jpg'],
    ];

    public const COLORES = [
        '#0B3158' => 'Azul institucional', '#13678A' => 'Azul océano', '#28664D' => 'Verde',
        '#684A83' => 'Morado', '#A45640' => 'Terracota', '#167C80' => 'Turquesa',
        '#B88B21' => 'Dorado', '#3D4652' => 'Gris oscuro',
    ];

    private const MIME = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(private readonly GestionarArchivoPrivadoCampusService $archivos) {}

    public function opciones(): array
    {
        return array_merge(['predeterminada', 'personalizada'], array_map(fn ($clave) => 'institucional:'.$clave, array_keys(self::PORTADAS)), array_map(fn ($color) => 'color:'.$color, array_keys(self::COLORES)));
    }

    public function resolver(AulaVirtual $aula): array
    {
        $segmento = $aula->grupoHistorico?->nivelHistorico?->programaHistorico?->segmento;
        $predeterminada = match ($segmento) {
            'niños' => asset(self::PORTADAS['ingles_ninos']['ruta']),
            'jóvenes_adultos' => asset(self::PORTADAS['ingles_adultos']['ruta']),
            default => null,
        };
        $resultado = ['seleccion' => 'predeterminada', 'imagen' => $predeterminada, 'color' => null, 'predeterminada' => $predeterminada, 'personalizada' => false];
        if ($aula->portada_clave && isset(self::PORTADAS[$aula->portada_clave])) {
            return array_replace($resultado, ['seleccion' => 'institucional:'.$aula->portada_clave, 'imagen' => asset(self::PORTADAS[$aula->portada_clave]['ruta']), 'personalizada' => true]);
        }
        if ($aula->portada_color && isset(self::COLORES[$aula->portada_color])) {
            return array_replace($resultado, ['seleccion' => 'color:'.$aula->portada_color, 'imagen' => null, 'color' => $aula->portada_color, 'personalizada' => true]);
        }
        if ($archivo = $this->archivoDisponible($aula)) {
            return array_replace($resultado, ['seleccion' => 'personalizada', 'imagen' => route('campus.aulas.portada.archivo', [$aula, $archivo->id]), 'personalizada' => true]);
        }

        return $resultado;
    }

    public function archivoDisponible(AulaVirtual $aula): ?AulaArchivo
    {
        if (! $aula->portada_archivo_id) {
            return null;
        }
        $archivo = $aula->portadaArchivo;
        if (! $archivo || ! $this->pertenece($aula, $archivo) || $archivo->estado !== 'disponible'
            || (self::MIME[$archivo->extension] ?? null) !== $archivo->mime_type
            || ! Storage::disk('local')->exists($archivo->ruta_archivo)) {
            return null;
        }

        return $archivo;
    }

    public function guardar(AulaVirtual $aula, User $actor, string $seleccion, ?UploadedFile $imagen): void
    {
        Gate::forUser($actor)->authorize('manageSections', $aula);
        if (! in_array($seleccion, $this->opciones(), true)) {
            throw ValidationException::withMessages(['seleccion' => 'Selecciona una apariencia autorizada.']);
        }

        $nuevo = null;
        if ($seleccion === 'personalizada' && $imagen) {
            $this->validarImagen($imagen);
            $nuevo = $this->archivos->guardar($imagen, 'imagen', $aula, $actor, 'portadas');
        }

        try {
            $anterior = DB::transaction(function () use ($aula, $actor, $seleccion, $nuevo): ?AulaArchivo {
                $grupo = Grupo::query()->lockForUpdate()->findOrFail($aula->grupo_id);
                $bloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
                Gate::forUser($actor)->authorize('manageSections', $bloqueada);
                abort_unless($grupo->estado !== 'cancelado' && (! $grupo->fecha_fin || now()->startOfDay()->lte($grupo->fecha_fin)), 403);
                $anterior = $bloqueada->portadaArchivo;
                $valores = ['portada_clave' => null, 'portada_color' => null, 'portada_archivo_id' => null];
                if (str_starts_with($seleccion, 'institucional:')) {
                    $valores['portada_clave'] = substr($seleccion, strlen('institucional:'));
                } elseif (str_starts_with($seleccion, 'color:')) {
                    $valores['portada_color'] = substr($seleccion, strlen('color:'));
                } elseif ($seleccion === 'personalizada') {
                    $archivo = $nuevo ?? $this->archivoDisponible($bloqueada);
                    if (! $archivo || ! $this->pertenece($bloqueada, $archivo)) {
                        throw ValidationException::withMessages(['imagen' => 'Selecciona una imagen para la portada.']);
                    }
                    $valores['portada_archivo_id'] = $archivo->id;
                }
                $bloqueada->update($valores);

                return $anterior && $anterior->id !== $valores['portada_archivo_id'] && $this->pertenece($bloqueada, $anterior) ? $anterior : null;
            }, 3);
        } catch (Throwable $exception) {
            if ($nuevo) {
                $this->limpiar($nuevo);
            }
            throw $exception;
        }

        if ($anterior) {
            $this->limpiar($anterior);
        }
    }

    private function pertenece(AulaVirtual $aula, AulaArchivo $archivo): bool
    {
        return $archivo->disco === 'local'
            && preg_match('~\Acampus/'.(int) $aula->id.'/portadas/[a-f0-9-]{36}\.(?:jpg|jpeg|png|webp)\z~D', $archivo->ruta_archivo) === 1;
    }

    private function validarImagen(UploadedFile $imagen): void
    {
        $extension = strtolower($imagen->getClientOriginalExtension());
        $info = $imagen->isValid() ? @getimagesize($imagen->getRealPath()) : false;
        if (! $info || ! isset(self::MIME[$extension]) || $info['mime'] !== self::MIME[$extension] || $imagen->getMimeType() !== self::MIME[$extension]) {
            throw ValidationException::withMessages(['imagen' => 'Selecciona una imagen JPEG, PNG o WebP válida.']);
        }
        if ($imagen->getSize() > 3 * 1024 * 1024 || $info[0] < 320 || $info[1] < 120 || $info[0] > 4096 || $info[1] > 2560 || $info[0] * $info[1] > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['imagen' => 'La imagen debe pesar hasta 3 MB y medir entre 320 × 120 y 4096 × 2560 píxeles.']);
        }
        $decodificada = @imagecreatefromstring(file_get_contents($imagen->getRealPath()));
        if (! $decodificada) {
            throw ValidationException::withMessages(['imagen' => 'No se pudo leer la imagen seleccionada.']);
        }
        imagedestroy($decodificada);
    }

    private function limpiar(AulaArchivo $archivo): void
    {
        try {
            $this->archivos->eliminarSiHuerfano($archivo);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
