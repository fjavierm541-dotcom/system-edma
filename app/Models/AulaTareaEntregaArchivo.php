<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaTareaEntregaArchivo extends Model
{
    protected $table = 'aula_tarea_entrega_archivos';

    protected $fillable = [
        'aula_tarea_entrega_version_id',
        'archivo_id',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(AulaTareaEntregaVersion::class, 'aula_tarea_entrega_version_id');
    }

    public function archivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'archivo_id');
    }
}
