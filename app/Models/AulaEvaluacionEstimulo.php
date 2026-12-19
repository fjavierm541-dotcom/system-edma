<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaEvaluacionEstimulo extends Model
{
    protected $table = 'aula_evaluacion_estimulos';

    protected $fillable = [
        'aula_evaluacion_id',
        'titulo',
        'contenido_texto',
        'url_externa',
    ];

    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacion::class, 'aula_evaluacion_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(AulaEvaluacionEstimuloArchivo::class, 'aula_evaluacion_estimulo_id');
    }

    public function preguntas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionPregunta::class, 'aula_evaluacion_estimulo_id');
    }
}
