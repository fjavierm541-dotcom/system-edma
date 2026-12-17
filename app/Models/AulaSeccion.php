<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaSeccion extends Model
{
    protected $table = 'aula_secciones';

    protected $fillable = [
        'aula_virtual_id',
        'titulo',
        'descripcion',
        'orden',
        'estado',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function aulaVirtual(): BelongsTo
    {
        return $this->belongsTo(AulaVirtual::class, 'aula_virtual_id');
    }

    public function contenidos(): HasMany
    {
        return $this->hasMany(AulaContenido::class, 'aula_seccion_id');
    }
}
