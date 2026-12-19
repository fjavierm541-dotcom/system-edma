<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaEvaluacionIntentoOpcion extends Model
{
    protected $table = 'aula_evaluacion_intento_opciones';

    protected $fillable = [
        'aula_evaluacion_intento_pregunta_id',
        'aula_pregunta_opcion_id',
        'orden',
        'seleccionada',
    ];

    protected $casts = [
        'orden' => 'integer',
        'seleccionada' => 'boolean',
    ];

    public function intentoPregunta(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacionIntentoPregunta::class, 'aula_evaluacion_intento_pregunta_id');
    }

    public function preguntaOpcion(): BelongsTo
    {
        return $this->belongsTo(AulaPreguntaOpcion::class, 'aula_pregunta_opcion_id');
    }
}
