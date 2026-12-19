<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaMaterial extends Model
{
    protected $table = 'aula_materiales';

    protected $fillable = [
        'aula_contenido_id',
        'tipo_recurso',
        'archivo_id',
        'url_externa',
        'contenido_texto',
    ];

    public function contenido(): BelongsTo
    {
        return $this->belongsTo(AulaContenido::class, 'aula_contenido_id');
    }

    public function archivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'archivo_id');
    }
}
