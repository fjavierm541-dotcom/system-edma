<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaArchivo extends Model
{
    protected $table = 'aula_archivos';

    protected $fillable = [
        'disco',
        'ruta_archivo',
        'nombre_original',
        'extension',
        'mime_type',
        'tamano_bytes',
        'sha256',
        'estado',
        'subido_por',
    ];

    protected $casts = [
        'tamano_bytes' => 'integer',
    ];

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }

    public function materiales(): HasMany
    {
        return $this->hasMany(AulaMaterial::class, 'archivo_id');
    }

    public function aulasComoPortada(): HasMany
    {
        return $this->hasMany(AulaVirtual::class, 'portada_archivo_id');
    }

    public function vinculos(): HasMany
    {
        return $this->hasMany(AulaArchivoVinculo::class, 'archivo_id');
    }

    public function calificacionArchivos(): HasMany
    {
        return $this->hasMany(AulaCalificacionArchivo::class, 'archivo_id');
    }

    public function tareaEntregaArchivos(): HasMany
    {
        return $this->hasMany(AulaTareaEntregaArchivo::class, 'archivo_id');
    }

    public function preguntaOpciones(): HasMany
    {
        return $this->hasMany(AulaPreguntaOpcion::class, 'archivo_id');
    }

    public function preguntaArchivos(): HasMany
    {
        return $this->hasMany(AulaPreguntaArchivo::class, 'archivo_id');
    }

    public function evaluacionEstimuloArchivos(): HasMany
    {
        return $this->hasMany(AulaEvaluacionEstimuloArchivo::class, 'archivo_id');
    }

    public function evaluacionIntentoArchivos(): HasMany
    {
        return $this->hasMany(AulaEvaluacionIntentoArchivo::class, 'archivo_id');
    }

    public function anuncioArchivos(): HasMany
    {
        return $this->hasMany(AulaAnuncioArchivo::class, 'archivo_id');
    }
}
