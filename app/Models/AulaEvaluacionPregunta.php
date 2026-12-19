<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaEvaluacionPregunta extends Model
{
    protected $table = 'aula_evaluacion_preguntas';

    protected $fillable = [
        'aula_evaluacion_id',
        'aula_pregunta_version_id',
        'aula_evaluacion_estimulo_id',
        'puntos_maximos',
        'orden',
    ];

    protected $casts = [
        'puntos_maximos' => 'decimal:2',
        'orden' => 'integer',
    ];

    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacion::class, 'aula_evaluacion_id');
    }

    public function preguntaVersion(): BelongsTo
    {
        return $this->belongsTo(AulaPreguntaVersion::class, 'aula_pregunta_version_id');
    }

    public function estimulo(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacionEstimulo::class, 'aula_evaluacion_estimulo_id');
    }

    public function intentoPreguntas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionIntentoPregunta::class, 'aula_evaluacion_pregunta_id');
    }
}
