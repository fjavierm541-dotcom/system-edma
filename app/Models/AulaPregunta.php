<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AulaPregunta extends Model
{
    use SoftDeletes;

    protected $table = 'aula_preguntas';

    protected $fillable = [
        'aula_virtual_id',
        'creado_por',
    ];

    public function aulaVirtual(): BelongsTo
    {
        return $this->belongsTo(AulaVirtual::class, 'aula_virtual_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(AulaPreguntaVersion::class, 'aula_pregunta_id');
    }
}
