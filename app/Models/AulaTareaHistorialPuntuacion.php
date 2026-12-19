<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaTareaHistorialPuntuacion extends Model
{
    protected $table = 'aula_tarea_historial_puntuaciones';

    protected $fillable = [
        'aula_tarea_entrega_version_id',
        'puntos_anteriores',
        'puntos_nuevos',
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

    public function version(): BelongsTo
    {
        return $this->belongsTo(AulaTareaEntregaVersion::class, 'aula_tarea_entrega_version_id');
    }

    public function cambiadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cambiado_por');
    }
}
