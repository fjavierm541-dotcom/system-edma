<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaPreguntaVersion extends Model
{
    protected $table = 'aula_pregunta_versiones';

    protected $fillable = [
        'aula_pregunta_id',
        'numero_version',
        'tipo',
        'enunciado',
        'modo_calificacion',
        'distingue_mayusculas',
        'url_externa',
        'creada_por',
        'congelada_at',
    ];

    protected $casts = [
        'numero_version' => 'integer',
        'distingue_mayusculas' => 'boolean',
        'congelada_at' => 'datetime',
    ];

    protected $hidden = [
        'respuestasAceptadas',
        'respuestas_aceptadas',
    ];

    public function pregunta(): BelongsTo
    {
        return $this->belongsTo(AulaPregunta::class, 'aula_pregunta_id')->withTrashed();
    }

    public function creadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creada_por');
    }

    public function opciones(): HasMany
    {
        return $this->hasMany(AulaPreguntaOpcion::class, 'aula_pregunta_version_id');
    }

    public function respuestasAceptadas(): HasMany
    {
        return $this->hasMany(AulaPreguntaRespuestaAceptada::class, 'aula_pregunta_version_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(AulaPreguntaArchivo::class, 'aula_pregunta_version_id');
    }

    public function evaluacionPreguntas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionPregunta::class, 'aula_pregunta_version_id');
    }
}
