<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaTareaEntregaVersion extends Model
{
    protected $table = 'aula_tarea_entrega_versiones';

    protected $fillable = [
        'aula_tarea_entrega_id',
        'numero_intento',
        'estado',
        'contenido_texto',
        'enviada_at',
        'fecha_limite_aplicada',
        'puntos_obtenidos',
        'retroalimentacion',
        'calificada_por',
        'calificada_at',
        'devuelta_por',
        'devuelta_at',
        'motivo_devolucion',
    ];

    protected $casts = [
        'numero_intento' => 'integer',
        'enviada_at' => 'datetime',
        'fecha_limite_aplicada' => 'datetime',
        'puntos_obtenidos' => 'decimal:2',
        'calificada_at' => 'datetime',
        'devuelta_at' => 'datetime',
    ];

    public function scopePendientesDeRevision(Builder $query, iterable $aulas): Builder
    {
        return $query->where('estado', 'enviada')
            ->whereNull('calificada_at')
            ->whereNull('devuelta_at')
            ->whereHas('entrega.tarea.actividad.contenido.seccion', fn ($seccion) => $seccion->whereIn('aula_virtual_id', $aulas));
    }

    public function entrega(): BelongsTo
    {
        return $this->belongsTo(AulaTareaEntrega::class, 'aula_tarea_entrega_id');
    }

    public function calificadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calificada_por');
    }

    public function devueltaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'devuelta_por');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(AulaTareaEntregaArchivo::class, 'aula_tarea_entrega_version_id');
    }

    public function enlaces(): HasMany
    {
        return $this->hasMany(AulaTareaEntregaEnlace::class, 'aula_tarea_entrega_version_id');
    }

    public function historialPuntuaciones(): HasMany
    {
        return $this->hasMany(AulaTareaHistorialPuntuacion::class, 'aula_tarea_entrega_version_id');
    }
}
