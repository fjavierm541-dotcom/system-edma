<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AulaActividad extends Model
{
    protected $table = 'aula_actividades';

    protected $fillable = [
        'aula_contenido_id',
        'aula_bloque_calificacion_id',
        'categoria',
        'categoria_otro',
        'puntos_maximos',
        'fecha_actividad',
    ];

    protected $casts = [
        'puntos_maximos' => 'decimal:2',
        'fecha_actividad' => 'datetime',
    ];

    public function contenido(): BelongsTo
    {
        return $this->belongsTo(AulaContenido::class, 'aula_contenido_id');
    }

    public function bloqueCalificacion(): BelongsTo
    {
        return $this->belongsTo(AulaBloqueCalificacion::class, 'aula_bloque_calificacion_id');
    }

    public function tarea(): HasOne
    {
        return $this->hasOne(AulaTarea::class, 'aula_actividad_id');
    }

    public function evaluacion(): HasOne
    {
        return $this->hasOne(AulaEvaluacion::class, 'aula_actividad_id');
    }

    public function calificaciones(): HasMany
    {
        return $this->hasMany(AulaCalificacion::class, 'aula_actividad_id');
    }
}
