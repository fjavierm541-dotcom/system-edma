<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaVirtual extends Model
{
    protected $table = 'aulas_virtuales';

    protected $fillable = [
        'grupo_id',
        'descripcion',
        'estado',
        'activada_at',
        'cerrada_at',
        'acceso_estudiantes_hasta',
        'archivada_at',
        'portada_clave',
        'portada_color',
        'portada_archivo_id',
    ];

    protected $casts = [
        'activada_at' => 'datetime',
        'cerrada_at' => 'datetime',
        'acceso_estudiantes_hasta' => 'datetime',
        'archivada_at' => 'datetime',
    ];

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    public function portadaArchivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'portada_archivo_id');
    }

    /**
     * Relación exclusiva para consultas históricas previamente autorizadas.
     */
    public function grupoHistorico(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id')->withTrashed();
    }

    public function secciones(): HasMany
    {
        return $this->hasMany(AulaSeccion::class, 'aula_virtual_id');
    }

    public function bloquesCalificacion(): HasMany
    {
        return $this->hasMany(AulaBloqueCalificacion::class, 'aula_virtual_id');
    }

    public function preguntas(): HasMany
    {
        return $this->hasMany(AulaPregunta::class, 'aula_virtual_id');
    }

    public function sesionesClase(): HasMany
    {
        return $this->hasMany(AulaSesionClase::class, 'aula_virtual_id');
    }

    public function anuncios(): HasMany
    {
        return $this->hasMany(AulaAnuncio::class, 'aula_virtual_id');
    }
}
