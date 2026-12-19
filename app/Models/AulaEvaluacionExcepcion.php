<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaEvaluacionExcepcion extends Model
{
    protected $table = 'aula_evaluacion_excepciones';

    protected $fillable = [
        'aula_evaluacion_id',
        'matricula_id',
        'intentos_adicionales',
        'minutos_adicionales',
        'disponible_desde_autorizado',
        'cierre_autorizado',
        'motivo',
        'autorizado_por',
        'autorizado_at',
        'revocado_por',
        'revocado_at',
        'motivo_revocacion',
    ];

    protected $casts = [
        'intentos_adicionales' => 'integer',
        'minutos_adicionales' => 'integer',
        'disponible_desde_autorizado' => 'datetime',
        'cierre_autorizado' => 'datetime',
        'autorizado_at' => 'datetime',
        'revocado_at' => 'datetime',
    ];

    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacion::class, 'aula_evaluacion_id');
    }

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(Matricula::class, 'matricula_id');
    }

    public function autorizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autorizado_por');
    }

    public function revocadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revocado_por');
    }
}
