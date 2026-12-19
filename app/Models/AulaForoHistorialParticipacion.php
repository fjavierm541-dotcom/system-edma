<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaForoHistorialParticipacion extends Model
{
    protected $table = 'aula_foro_historial_participaciones';

    protected $fillable = [
        'aula_foro_participacion_id',
        'accion',
        'contenido_anterior',
        'contenido_nuevo',
        'estado_anterior',
        'estado_nuevo',
        'motivo',
        'cambiado_por',
        'cambiado_at',
    ];

    protected $casts = [
        'cambiado_at' => 'datetime',
    ];

    public function participacion(): BelongsTo
    {
        return $this->belongsTo(AulaForoParticipacion::class, 'aula_foro_participacion_id');
    }

    public function cambiadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cambiado_por');
    }
}
