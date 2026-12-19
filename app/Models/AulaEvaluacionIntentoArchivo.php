<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaEvaluacionIntentoArchivo extends Model
{
    protected $table = 'aula_evaluacion_intento_archivos';

    protected $fillable = [
        'aula_evaluacion_intento_pregunta_id',
        'archivo_id',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function intentoPregunta(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacionIntentoPregunta::class, 'aula_evaluacion_intento_pregunta_id');
    }

    public function archivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'archivo_id');
    }
}
