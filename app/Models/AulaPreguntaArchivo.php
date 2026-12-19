<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaPreguntaArchivo extends Model
{
    protected $table = 'aula_pregunta_archivos';

    protected $fillable = [
        'aula_pregunta_version_id',
        'archivo_id',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(AulaPreguntaVersion::class, 'aula_pregunta_version_id');
    }

    public function archivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'archivo_id');
    }
}
