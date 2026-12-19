<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaTareaExcepcion extends Model
{
    protected $table = 'aula_tarea_excepciones';

    protected $fillable = [
        'aula_tarea_entrega_id',
        'intentos_adicionales',
        'autoriza_reenvio',
        'fecha_limite_autorizada',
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
        'autoriza_reenvio' => 'boolean',
        'fecha_limite_autorizada' => 'datetime',
        'cierre_autorizado' => 'datetime',
        'autorizado_at' => 'datetime',
        'revocado_at' => 'datetime',
    ];

    public function entrega(): BelongsTo
    {
        return $this->belongsTo(AulaTareaEntrega::class, 'aula_tarea_entrega_id');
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
