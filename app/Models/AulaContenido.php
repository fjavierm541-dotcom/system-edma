<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AulaContenido extends Model
{
    use SoftDeletes;

    protected $table = 'aula_contenidos';

    protected $fillable = [
        'aula_seccion_id',
        'tipo',
        'titulo',
        'descripcion',
        'orden',
        'estado',
        'creado_por',
        'publicado_at',
    ];

    protected $casts = [
        'orden' => 'integer',
        'publicado_at' => 'datetime',
    ];

    public function seccion(): BelongsTo
    {
        return $this->belongsTo(AulaSeccion::class, 'aula_seccion_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
