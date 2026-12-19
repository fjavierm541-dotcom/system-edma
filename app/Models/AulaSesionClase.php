<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaSesionClase extends Model
{
    protected $table = 'aula_sesiones_clase';

    protected $fillable = [
        'aula_virtual_id',
        'inicio_at',
        'fin_at',
        'estado',
        'observaciones',
        'creado_por',
        'listado_generado_at',
        'registrada_por',
        'registrada_at',
        'cancelada_por',
        'cancelada_at',
        'motivo_cancelacion',
    ];

    protected $casts = [
        'inicio_at' => 'datetime',
        'fin_at' => 'datetime',
        'listado_generado_at' => 'datetime',
        'registrada_at' => 'datetime',
        'cancelada_at' => 'datetime',
    ];

    public function aulaVirtual(): BelongsTo
    {
        return $this->belongsTo(AulaVirtual::class, 'aula_virtual_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function registradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }

    public function canceladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelada_por');
    }

    public function asistencias(): HasMany
    {
        return $this->hasMany(AulaAsistencia::class, 'aula_sesion_clase_id');
    }
}
