<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaTareaModalidad extends Model
{
    protected $table = 'aula_tarea_modalidades';

    protected $fillable = [
        'aula_tarea_id',
        'modalidad',
    ];

    public function tarea(): BelongsTo
    {
        return $this->belongsTo(AulaTarea::class, 'aula_tarea_id');
    }
}
