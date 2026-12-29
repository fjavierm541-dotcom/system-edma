<?php

namespace App\Services\Campus\Archivos;

use App\Models\AulaArchivo;
use App\Models\AulaVirtual;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class GestionarArchivoPrivadoCampusService
{
    private const DISCO = 'local';

    private const REGLAS = [
        'documento' => [
            'max' => 25 * 1024 * 1024,
            'extensiones' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt'],
            'mimes' => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'text/plain', 'application/zip',
            ],
        ],
        'imagen' => [
            'max' => 10 * 1024 * 1024,
            'extensiones' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
            'mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        ],
        'audio' => [
            'max' => 20 * 1024 * 1024,
            'extensiones' => ['mp3', 'wav', 'm4a', 'ogg'],
            'mimes' => ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/mp4', 'audio/ogg'],
        ],
        'video' => [
            'max' => 50 * 1024 * 1024,
            'extensiones' => ['mp4', 'webm', 'mov'],
            'mimes' => ['video/mp4', 'video/webm', 'video/quicktime'],
        ],
    ];

    public function guardar(
        UploadedFile $archivo,
        string $tipo,
        AulaVirtual $aula,
        User $usuario,
        string $contexto
    ): AulaArchivo {
        $this->validar($archivo, $tipo);

        $extension = strtolower($archivo->getClientOriginalExtension());
        $ruta = sprintf(
            'campus/%d/%s/%s.%s',
            $aula->id,
            trim($contexto, '/'),
            Str::uuid(),
            $extension
        );

        try {
            $rutaGuardada = Storage::disk(self::DISCO)->putFileAs(dirname($ruta), $archivo, basename($ruta));
            if ($rutaGuardada !== $ruta) {
                throw ValidationException::withMessages([
                    'archivo' => 'No fue posible almacenar el archivo. Intenta nuevamente.',
                ]);
            }

            return AulaArchivo::query()->create([
                'disco' => self::DISCO,
                'ruta_archivo' => $ruta,
                'nombre_original' => Str::limit(basename($archivo->getClientOriginalName()), 255, ''),
                'extension' => $extension,
                'mime_type' => (string) $archivo->getMimeType(),
                'tamano_bytes' => $archivo->getSize(),
                'sha256' => hash_file('sha256', $archivo->getRealPath()),
                'estado' => 'disponible',
                'subido_por' => $usuario->id,
            ]);
        } catch (Throwable $exception) {
            Storage::disk(self::DISCO)->delete($ruta);
            throw $exception;
        }
    }

    public function eliminarSiHuerfano(AulaArchivo $archivo): void
    {
        DB::transaction(function () use ($archivo): void {
            $archivo = AulaArchivo::query()->lockForUpdate()->find($archivo->id);
            if (! $archivo
                || $archivo->materiales()->exists()
                || $archivo->aulasComoPortada()->exists()
                || $archivo->vinculos()->exists()
                || $archivo->calificacionArchivos()->exists()
                || $archivo->tareaEntregaArchivos()->exists()
                || $archivo->anuncioArchivos()->exists()
                || $archivo->preguntaOpciones()->exists()
                || $archivo->preguntaArchivos()->exists()
                || $archivo->evaluacionEstimuloArchivos()->exists()
                || $archivo->evaluacionIntentoArchivos()->exists()
            ) {
                return;
            }

            if (! $archivo->delete()) {
                return;
            }
            if (! Storage::disk($archivo->disco)->delete($archivo->ruta_archivo)) {
                throw new \RuntimeException('No fue posible retirar el archivo huérfano.');
            }
        });
    }

    public function guardarDetectado(UploadedFile $archivo, AulaVirtual $aula, User $usuario, string $contexto): AulaArchivo
    {
        $extension = strtolower($archivo->getClientOriginalExtension());
        foreach (self::REGLAS as $tipo => $regla) {
            if (in_array($extension, $regla['extensiones'], true)) {
                return $this->guardar($archivo, $tipo, $aula, $usuario, $contexto);
            }
        }

        throw ValidationException::withMessages(['archivo' => 'El formato del archivo no está permitido.']);
    }

    private function validar(UploadedFile $archivo, string $tipo): void
    {
        $regla = self::REGLAS[$tipo] ?? null;
        $extension = strtolower($archivo->getClientOriginalExtension());
        $mime = (string) $archivo->getMimeType();

        if (! $regla || ! $archivo->isValid()) {
            throw ValidationException::withMessages(['archivo' => 'El archivo recibido no es válido.']);
        }

        if (
            ! in_array($extension, $regla['extensiones'], true)
            || ! in_array($mime, $regla['mimes'], true)
            || ! $this->extensionCompatibleConMime($extension, $mime, $archivo)
        ) {
            throw ValidationException::withMessages([
                'archivo' => 'El formato real del archivo no corresponde al tipo seleccionado.',
            ]);
        }

        if ((int) $archivo->getSize() > $regla['max']) {
            throw ValidationException::withMessages([
                'archivo' => 'El archivo supera el tamaño permitido para este tipo de recurso.',
            ]);
        }
    }

    private function extensionCompatibleConMime(
        string $extension,
        string $mime,
        UploadedFile $archivo
    ): bool {
        $compatibles = [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'ppt' => ['application/vnd.ms-powerpoint'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            'xls' => ['application/vnd.ms-excel'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'txt' => ['text/plain'],
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
            'webp' => ['image/webp'], 'gif' => ['image/gif'],
            'mp3' => ['audio/mpeg'], 'wav' => ['audio/wav', 'audio/x-wav'],
            'm4a' => ['audio/mp4'], 'ogg' => ['audio/ogg'],
            'mp4' => ['video/mp4'], 'webm' => ['video/webm'], 'mov' => ['video/quicktime'],
        ];

        if (! in_array($mime, $compatibles[$extension] ?? [], true)) {
            return false;
        }

        if ($mime !== 'application/zip') {
            return true;
        }

        if (! class_exists(\ZipArchive::class)) {
            return false;
        }

        $zip = new \ZipArchive;
        if ($zip->open($archivo->getRealPath()) !== true) {
            return false;
        }

        $valido = $zip->locateName('[Content_Types].xml') !== false
            && match ($extension) {
                'docx' => $zip->locateName('word/document.xml') !== false,
                'pptx' => $zip->locateName('ppt/presentation.xml') !== false,
                'xlsx' => $zip->locateName('xl/workbook.xml') !== false,
                default => false,
            };
        $zip->close();

        return $valido;
    }
}
