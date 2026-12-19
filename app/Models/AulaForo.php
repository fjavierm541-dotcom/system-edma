<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AulaForo extends Model
{
    protected $table = 'aula_foros';

    protected $fillable = [
        'aula_contenido_id',
        'disponible_desde',
        'cierre_at',
    ];

    protected $casts = [
        'disponible_desde' => 'datetime',
        'cierre_at' => 'datetime',
    ];

    public function contenido(): BelongsTo
    {
        return $this->belongsTo(AulaContenido::class, 'aula_contenido_id');
    }

    public function participaciones(): HasMany
    {
        return $this->hasMany(AulaForoParticipacion::class, 'aula_foro_id');
    }
}
