<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaPreguntaOpcion extends Model
{
    protected $table = 'aula_pregunta_opciones';

    protected $fillable = [
        'aula_pregunta_version_id',
        'texto',
        'archivo_id',
        'es_correcta',
        'orden',
    ];

    protected $casts = [
        'es_correcta' => 'boolean',
        'orden' => 'integer',
    ];

    protected $hidden = [
        'es_correcta',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(AulaPreguntaVersion::class, 'aula_pregunta_version_id');
    }

    public function archivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'archivo_id');
    }

    public function intentoOpciones(): HasMany
    {
        return $this->hasMany(AulaEvaluacionIntentoOpcion::class, 'aula_pregunta_opcion_id');
    }
}
