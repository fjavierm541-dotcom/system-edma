<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaEvaluacionIntento extends Model
{
    protected $table = 'aula_evaluacion_intentos';

    protected $fillable = [
        'aula_evaluacion_id',
        'matricula_id',
        'numero_intento',
        'estado',
        'iniciado_at',
        'vence_at',
        'enviado_at',
        'motivo_finalizacion',
        'orden_actual',
    ];

    protected $casts = [
        'numero_intento' => 'integer',
        'iniciado_at' => 'datetime',
        'vence_at' => 'datetime',
        'enviado_at' => 'datetime',
        'orden_actual' => 'integer',
    ];

    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacion::class, 'aula_evaluacion_id');
    }

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(Matricula::class, 'matricula_id')->withTrashed();
    }

    public function preguntas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionIntentoPregunta::class, 'aula_evaluacion_intento_id');
    }
}
