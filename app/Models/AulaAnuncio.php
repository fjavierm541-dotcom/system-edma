<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AulaAnuncio extends Model
{
    use SoftDeletes;

    protected $table = 'aula_anuncios';

    protected $fillable = [
        'aula_virtual_id',
        'titulo',
        'contenido',
        'creado_por',
        'publicado_por',
        'estado',
        'fijado',
        'publicar_at',
        'publicado_at',
    ];

    protected $casts = [
        'fijado' => 'boolean',
        'publicar_at' => 'datetime',
        'publicado_at' => 'datetime',
    ];

    public function aulaVirtual(): BelongsTo
    {
        return $this->belongsTo(AulaVirtual::class, 'aula_virtual_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function publicadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publicado_por');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(AulaAnuncioArchivo::class, 'aula_anuncio_id');
    }
}
