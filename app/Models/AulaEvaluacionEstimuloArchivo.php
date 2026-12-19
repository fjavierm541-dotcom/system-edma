<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaEvaluacionEstimuloArchivo extends Model
{
    protected $table = 'aula_evaluacion_estimulo_archivos';

    protected $fillable = [
        'aula_evaluacion_estimulo_id',
        'archivo_id',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function estimulo(): BelongsTo
    {
        return $this->belongsTo(AulaEvaluacionEstimulo::class, 'aula_evaluacion_estimulo_id');
    }

    public function archivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'archivo_id');
    }
}
