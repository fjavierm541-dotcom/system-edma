<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaEvaluacionHistorialRespuesta extends Model
{
    protected $table = 'aula_evaluacion_historial_respuestas';

    protected $fillable = [
        'aula_evaluacion_intento_pregunta_id',
        'puntos_anteriores',
        'puntos_nuevos',
        'origen_anterior',
        'origen_nuevo',
        'retroalimentacion_anterior',
        'retroalimentacion_nueva',
        'motivo',
        'cambiado_por',
        'cambiado_at',
    ];

    protected $casts = [
        'puntos_anteriores' => 'decimal:2',
        'puntos_nuevos' => 'decimal:2',
        'cambiado_at' => 'datetime',
    ];

    public function intentoPregunta(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacionIntentoPregunta::class, 'aula_evaluacion_intento_pregunta_id');
    }

    public function cambiadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cambiado_por');
    }
}
