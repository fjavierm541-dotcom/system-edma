<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaBloqueCalificacion extends Model
{
    protected $table = 'aula_bloques_calificacion';

    protected $fillable = [
        'aula_virtual_id',
        'titulo',
        'descripcion',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function aulaVirtual(): BelongsTo
    {
        return $this->belongsTo(AulaVirtual::class, 'aula_virtual_id');
    }

    public function actividades(): HasMany
    {
        return $this->hasMany(AulaActividad::class, 'aula_bloque_calificacion_id');
    }
}
