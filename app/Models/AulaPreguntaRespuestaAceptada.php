<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaPreguntaRespuestaAceptada extends Model
{
    protected $table = 'aula_pregunta_respuestas_aceptadas';

    protected $fillable = [
        'aula_pregunta_version_id',
        'respuesta',
    ];

    protected $hidden = [
        'respuesta',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(AulaPreguntaVersion::class, 'aula_pregunta_version_id');
    }
}
