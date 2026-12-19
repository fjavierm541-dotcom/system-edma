<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    public function actividad(): HasOne
    {
        return $this->hasOne(AulaActividad::class, 'aula_contenido_id');
    }

    public function foro(): HasOne
    {
        return $this->hasOne(AulaForo::class, 'aula_contenido_id');
    }

    public function material(): HasOne
    {
        return $this->hasOne(AulaMaterial::class, 'aula_contenido_id');
    }

    public function vinculosArchivos(): HasMany
    {
        return $this->hasMany(AulaArchivoVinculo::class, 'aula_contenido_id');
    }
}
