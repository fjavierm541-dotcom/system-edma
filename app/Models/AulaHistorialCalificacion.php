<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaHistorialCalificacion extends Model
{
    protected $table = 'aula_historial_calificaciones';

    protected $fillable = [
        'aula_calificacion_id',
        'tipo_cambio',
        'puntos_anteriores',
        'puntos_nuevos',
        'estado_anterior',
        'estado_nuevo',
        'origen_anterior',
        'origen_nuevo',
        'retroalimentacion_anterior',
        'retroalimentacion_nueva',
        'publicada_anterior_at',
        'publicada_nueva_at',
        'motivo',
        'cambiado_por',
        'cambiado_at',
    ];

    protected $casts = [
        'puntos_anteriores' => 'decimal:2',
        'puntos_nuevos' => 'decimal:2',
        'publicada_anterior_at' => 'datetime',
        'publicada_nueva_at' => 'datetime',
        'cambiado_at' => 'datetime',
    ];

    public function calificacion(): BelongsTo
    {
        return $this->belongsTo(AulaCalificacion::class, 'aula_calificacion_id');
    }

    public function cambiadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cambiado_por');
    }
}
