<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaTarea extends Model
{
    protected $table = 'aula_tareas';

    protected $fillable = [
        'aula_actividad_id',
        'disponible_desde',
        'fecha_limite',
        'cierre_entregas',
        'permite_tardias',
        'permite_reenvio',
        'intentos_maximos',
        'metodo_calificacion_intentos',
    ];

    protected $casts = [
        'disponible_desde' => 'datetime',
        'fecha_limite' => 'datetime',
        'cierre_entregas' => 'datetime',
        'permite_tardias' => 'boolean',
        'permite_reenvio' => 'boolean',
        'intentos_maximos' => 'integer',
    ];

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(AulaActividad::class, 'aula_actividad_id');
    }

    public function modalidades(): HasMany
    {
        return $this->hasMany(AulaTareaModalidad::class, 'aula_tarea_id');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(AulaTareaEntrega::class, 'aula_tarea_id');
    }
}
