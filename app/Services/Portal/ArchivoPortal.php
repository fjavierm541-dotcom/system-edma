<?php

namespace App\Services\Portal;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

enum ArchivoPortal: string
{
    case Documento = 'portal_documentos';
    case Fotografia = 'portal_fotografias';
    case Comprobante = 'portal_comprobantes';

    private const TIPOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function guardar(UploadedFile $archivo, string $directorio): string
    {
        try {
            if (! $archivo->isValid()) {
                throw new RuntimeException();
            }

            $tipo = $this->tipo($archivo->getRealPath());
            $ruta = $directorio.'/priv-'.Str::uuid().'.'.self::TIPOS[$tipo];
            $disco = Storage::disk($this->value);
            if (! $this->rutaValida($ruta) || $disco->exists($ruta)) {
                throw new RuntimeException();
            }

            $carga = $ruta;
            if (! $disco->putFileAs($directorio, $archivo, basename($ruta), 'private')
                || $disco->size($ruta) !== $archivo->getSize()) {
                throw new RuntimeException();
            }

            return $ruta;
        } catch (Throwable $error) {
            $this->descartarCarga($carga ?? null);
            Log::warning('Falló la escritura privada del Portal.', [
                'disco' => $this->value, 'tipo' => $error::class,
            ]);
            throw new RuntimeException('No se pudo guardar el archivo. Intente nuevamente.');
        }
    }

    // Solo compensa una carga de esta operación. Nunca toca el disco histórico.
    public function descartarCarga(?string $ruta): void
    {
        if (! $ruta || ! $this->rutaValida($ruta) || ! str_starts_with(basename($ruta), 'priv-')) {
            return;
        }

        [$tabla, $campo] = match ($this) {
            self::Documento => ['documentos_persona', 'ruta_archivo'],
            self::Fotografia => ['personas', 'foto_perfil'],
            self::Comprobante => ['comprobantes_pago', 'ruta_archivo'],
        };

        try {
            // Incluye registros históricos y evita borrar tras una confirmación ya realizada.
            if (! DB::table($tabla)->useWritePdo()->where($campo, $ruta)->exists()) {
                Storage::disk($this->value)->delete($ruta);
            }
        } catch (Throwable $error) {
            Log::warning('Carga privada pendiente de conciliación.', [
                'disco' => $this->value, 'tipo' => $error::class,
            ]);
        }
    }

    public function responder(
        string $ruta,
        string $nombre,
        bool $descargar = false,
        ?int $personaId = null,
        ?int $bytes = null
    ): StreamedResponse {
        // Se admite la barra inicial que normalizaban las vistas históricas de fotografías.
        if ($this === self::Fotografia && str_starts_with($ruta, '/personas/fotografias/')) {
            $ruta = substr($ruta, 1);
        }
        abort_unless($this->rutaValida($ruta), 404);
        if ($this === self::Documento) {
            abort_unless($personaId && str_starts_with($ruta, "personas/{$personaId}/documentos/"), 404);
        }

        try {
            $disco = Storage::disk($this->value);
            // P01.2-C retirará esta lectura. Un archivo nuevo nunca tiene respaldo público.
            if (config('filesystems.portal_lectura_historica')
                && ! str_starts_with(basename($ruta), 'priv-') && ! $disco->exists($ruta)) {
                $disco = Storage::disk('public');
            }

            $raiz = realpath($disco->path(''));
            $path = realpath($disco->path($ruta));
            if (! $raiz || ! $path || ! is_file($path)
                || $path !== $raiz.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $ruta)
                || ($bytes !== null && filesize($path) !== $bytes)) {
                throw new RuntimeException();
            }

            $tipo = $this->tipo($path);
            $extension = self::TIPOS[$tipo];
            $sufijo = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
            if ($extension !== ($sufijo === 'jpeg' ? 'jpg' : $sufijo)) {
                throw new RuntimeException();
            }

            $stream = $disco->readStream($ruta);
            if (! is_resource($stream)) {
                throw new RuntimeException();
            }
        } catch (Throwable) {
            abort(404, 'El archivo no se encuentra disponible.');
        }

        $base = pathinfo($nombre, PATHINFO_FILENAME);
        $base = trim(preg_replace('/[^\pL\pN ._-]/u', '_', $base) ?? '', '. ');
        $seguro = ($base ?: 'archivo').'.'.$extension;

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $tipo,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $descargar ? 'attachment' : 'inline', $seguro, 'archivo.'.$extension
            ),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "frame-ancestors 'self'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }

    private function rutaValida(string $ruta): bool
    {
        $directorio = match ($this) {
            self::Documento => 'personas/[1-9][0-9]*/documentos',
            self::Fotografia => 'personas/fotografias',
            self::Comprobante => 'comprobantes/(?:solicitudes|pagos)/[0-9]{4}/(?:0[1-9]|1[0-2])',
        };

        return preg_match('~\A'.$directorio.'/[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp|pdf)\z~D', $ruta) === 1;
    }

    private function tipo(string $path): string
    {
        $limite = $this === self::Fotografia ? 3 : 5;
        $bytes = filesize($path);
        if (! $bytes || $bytes > $limite * 1024 * 1024) {
            throw new RuntimeException();
        }

        $tipo = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! isset(self::TIPOS[$tipo])
            || ($this === self::Documento && $tipo === 'image/webp')
            || ($this === self::Fotografia && $tipo === 'application/pdf')) {
            throw new RuntimeException();
        }

        if ($tipo === 'application/pdf') {
            $final = file_get_contents($path, false, null, max(0, $bytes - 1024));
            if (file_get_contents($path, false, null, 0, 5) !== '%PDF-'
                || ! preg_match('/startxref\s+([0-9]+)\s+%%EOF\s*\z/', $final, $coincidencia)
                || (int) $coincidencia[1] >= $bytes) {
                throw new RuntimeException();
            }
        } elseif ((getimagesize($path)['mime'] ?? null) !== $tipo) {
            throw new RuntimeException();
        }

        return $tipo;
    }
}
