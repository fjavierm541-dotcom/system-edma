<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialEstadoMatricula extends Model
{
    protected $table = 'historial_estados_matricula';

    protected $fillable = [
        'matricula_id',
        'estado_anterior',
        'estado_nuevo',
        'motivo',
        'cambiado_por',
        'cambiado_at',
    ];

    protected $casts = [
        'cambiado_at' => 'datetime',
    ];

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(
            Matricula::class,
            'matricula_id'
        );
    }

    public function cambiadoPor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'cambiado_por'
        );
    }
}
