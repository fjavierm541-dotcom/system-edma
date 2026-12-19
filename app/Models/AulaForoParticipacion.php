<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaForoParticipacion extends Model
{
    protected $table = 'aula_foro_participaciones';

    protected $fillable = [
        'aula_foro_id',
        'autor_id',
        'matricula_id',
        'participacion_padre_id',
        'contenido',
        'estado',
        'editada_at',
    ];

    protected $casts = [
        'editada_at' => 'datetime',
    ];

    public function foro(): BelongsTo
    {
        return $this->belongsTo(AulaForo::class, 'aula_foro_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(Matricula::class, 'matricula_id')->withTrashed();
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(AulaForoParticipacion::class, 'participacion_padre_id');
    }

    public function respuestas(): HasMany
    {
        return $this->hasMany(AulaForoParticipacion::class, 'participacion_padre_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(AulaForoHistorialParticipacion::class, 'aula_foro_participacion_id');
    }
}
