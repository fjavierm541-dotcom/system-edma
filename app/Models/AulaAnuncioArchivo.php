<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AulaAnuncioArchivo extends Model
{
    protected $table = 'aula_anuncio_archivos';

    protected $fillable = [
        'aula_anuncio_id',
        'archivo_id',
        'titulo_visible',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function anuncio(): BelongsTo
    {
        return $this->belongsTo(AulaAnuncio::class, 'aula_anuncio_id');
    }

    public function archivo(): BelongsTo
    {
        return $this->belongsTo(AulaArchivo::class, 'archivo_id');
    }
}
