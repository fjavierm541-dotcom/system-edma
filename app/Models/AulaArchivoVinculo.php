<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaArchivoVinculo extends Model
{
    protected $table = 'aula_archivos_vinculos';

    protected $fillable = [
        'aula_contenido_id',
        'archivo_id',
        'titulo_visible',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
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
