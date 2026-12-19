<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaCalificacionArchivo extends Model
{
    protected $table = 'aula_calificacion_archivos';

    protected $fillable = [
        'aula_calificacion_id',
        'archivo_id',
        'titulo_visible',
        'orden',
        'agregado_por',
        'retirado_por',
        'retirado_at',
        'motivo_retiro',
    ];

    protected $casts = [
        'orden' => 'integer',
        'retirado_at' => 'datetime',
    ];

    public function calificacion(): BelongsTo
    {
        return $this->belongsTo(AulaCalificacion::class, 'aula_calificacion_id');
    }

    public function archivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'archivo_id');
    }

    public function agregadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agregado_por');
    }

    public function retiradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retirado_por');
    }
}
