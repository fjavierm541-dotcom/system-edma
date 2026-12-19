<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaAsistencia extends Model
{
    protected $table = 'aula_asistencias';

    protected $fillable = [
        'aula_sesion_clase_id',
        'matricula_id',
        'estado',
        'observaciones',
        'registrado_por',
        'registrado_at',
    ];

    protected $casts = [
        'registrado_at' => 'datetime',
    ];

    public function sesionClase(): BelongsTo
    {
        return $this->belongsTo(AulaSesionClase::class, 'aula_sesion_clase_id');
    }

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(Matricula::class, 'matricula_id')->withTrashed();
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(AulaHistorialAsistencia::class, 'aula_asistencia_id');
    }
}
