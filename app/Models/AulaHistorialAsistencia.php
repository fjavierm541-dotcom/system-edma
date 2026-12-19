<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaHistorialAsistencia extends Model
{
    protected $table = 'aula_historial_asistencias';

    protected $fillable = [
        'aula_asistencia_id',
        'estado_anterior',
        'estado_nuevo',
        'observaciones_anteriores',
        'observaciones_nuevas',
        'motivo',
        'cambiado_por',
        'cambiado_at',
    ];

    protected $casts = [
        'cambiado_at' => 'datetime',
    ];

    public function asistencia(): BelongsTo
    {
        return $this->belongsTo(AulaAsistencia::class, 'aula_asistencia_id');
    }

    public function cambiadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cambiado_por');
    }
}
