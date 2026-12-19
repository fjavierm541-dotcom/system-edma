<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaCalificacion extends Model
{
    protected $table = 'aula_calificaciones';

    protected $fillable = [
        'aula_actividad_id',
        'matricula_id',
        'puntos_obtenidos',
        'estado',
        'origen_puntuacion',
        'retroalimentacion',
        'calificada_por',
        'calificada_at',
        'publicada_por',
        'publicada_at',
        'primera_publicacion_at',
    ];

    protected $casts = [
        'puntos_obtenidos' => 'decimal:2',
        'calificada_at' => 'datetime',
        'publicada_at' => 'datetime',
        'primera_publicacion_at' => 'datetime',
    ];

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(AulaActividad::class, 'aula_actividad_id');
    }

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(Matricula::class, 'matricula_id');
    }

    public function calificadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calificada_por');
    }

    public function publicadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publicada_por');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(AulaHistorialCalificacion::class, 'aula_calificacion_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(AulaCalificacionArchivo::class, 'aula_calificacion_id');
    }
}
