<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaEvaluacion extends Model
{
    protected $table = 'aula_evaluaciones';

    protected $fillable = [
        'aula_actividad_id',
        'disponible_desde',
        'cierre_at',
        'duracion_minutos',
        'intentos_maximos',
        'metodo_calificacion_intentos',
        'barajar_preguntas',
        'barajar_opciones',
        'navegacion',
        'modo_resultados',
        'resultados_liberados_por',
        'resultados_liberados_at',
        'mostrar_respuestas_correctas',
        'congelada_at',
    ];

    protected $casts = [
        'disponible_desde' => 'datetime',
        'cierre_at' => 'datetime',
        'duracion_minutos' => 'integer',
        'intentos_maximos' => 'integer',
        'barajar_preguntas' => 'boolean',
        'barajar_opciones' => 'boolean',
        'resultados_liberados_at' => 'datetime',
        'mostrar_respuestas_correctas' => 'boolean',
        'congelada_at' => 'datetime',
    ];

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(AulaActividad::class, 'aula_actividad_id');
    }

    public function resultadosLiberadosPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resultados_liberados_por');
    }

    public function estimulos(): HasMany
    {
        return $this->hasMany(AulaEvaluacionEstimulo::class, 'aula_evaluacion_id');
    }

    public function preguntas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionPregunta::class, 'aula_evaluacion_id');
    }

    public function intentos(): HasMany
    {
        return $this->hasMany(AulaEvaluacionIntento::class, 'aula_evaluacion_id');
    }

    public function excepciones(): HasMany
    {
        return $this->hasMany(AulaEvaluacionExcepcion::class, 'aula_evaluacion_id');
    }
}
