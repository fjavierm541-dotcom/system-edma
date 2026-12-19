<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaEvaluacionIntentoPregunta extends Model
{
    protected $table = 'aula_evaluacion_intento_preguntas';

    protected $fillable = [
        'aula_evaluacion_intento_id',
        'aula_evaluacion_pregunta_id',
        'orden',
        'respuesta_texto',
        'respondida_at',
        'guardada_at',
        'revision_respuesta',
        'puntos_automaticos',
        'puntos_obtenidos',
        'origen_puntuacion',
        'retroalimentacion',
        'calificada_por',
        'calificada_at',
    ];

    protected $casts = [
        'orden' => 'integer',
        'respondida_at' => 'datetime',
        'guardada_at' => 'datetime',
        'revision_respuesta' => 'integer',
        'puntos_automaticos' => 'decimal:2',
        'puntos_obtenidos' => 'decimal:2',
        'calificada_at' => 'datetime',
    ];

    public function intento(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacionIntento::class, 'aula_evaluacion_intento_id');
    }

    public function evaluacionPregunta(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacionPregunta::class, 'aula_evaluacion_pregunta_id');
    }

    public function calificadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calificada_por');
    }

    public function opciones(): HasMany
    {
        return $this->hasMany(AulaEvaluacionIntentoOpcion::class, 'aula_evaluacion_intento_pregunta_id');
    }

    public function historialRespuestas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionHistorialRespuesta::class, 'aula_evaluacion_intento_pregunta_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(AulaEvaluacionIntentoArchivo::class, 'aula_evaluacion_intento_pregunta_id');
    }
}
