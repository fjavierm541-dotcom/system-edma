<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaTareaEntregaEnlace extends Model
{
    protected $table = 'aula_tarea_entrega_enlaces';

    protected $fillable = [
        'aula_tarea_entrega_version_id',
        'url_externa',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(AulaTareaEntregaVersion::class, 'aula_tarea_entrega_version_id');
    }
}
