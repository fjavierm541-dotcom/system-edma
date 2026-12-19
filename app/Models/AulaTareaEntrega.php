<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaTareaEntrega extends Model
{
    protected $table = 'aula_tarea_entregas';

    protected $fillable = [
        'aula_tarea_id',
        'matricula_id',
    ];

    public function tarea(): BelongsTo
    {
        return $this->belongsTo(AulaTarea::class, 'aula_tarea_id');
    }

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(Matricula::class, 'matricula_id');
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(AulaTareaEntregaVersion::class, 'aula_tarea_entrega_id');
    }

    public function excepciones(): HasMany
    {
        return $this->hasMany(AulaTareaExcepcion::class, 'aula_tarea_entrega_id');
    }
}
