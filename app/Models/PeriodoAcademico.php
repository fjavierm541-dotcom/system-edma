<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PeriodoAcademico extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'periodos_academicos';

    protected $fillable = [
        'codigo',
        'nombre',
        'fecha_inicio',
        'fecha_fin',
        'fecha_inicio_matricula',
        'fecha_fin_matricula',
        'calificaciones_desde',
        'calificaciones_hasta',
        'dias_acceso_post_cierre',
        'estado',
        'observaciones',
    ];

    protected $casts = [
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'fecha_inicio_matricula' => 'date',
        'fecha_fin_matricula' => 'date',
        'calificaciones_desde' => 'datetime',
        'calificaciones_hasta' => 'datetime',
        'dias_acceso_post_cierre' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function grupos(): HasMany
    {
        return $this->hasMany(
            Grupo::class,
            'periodo_academico_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeMatriculaAbierta(
        Builder $query
    ): Builder {
        return $query->where(
            'estado',
            'matricula_abierta'
        );
    }

    public function scopeEnCurso(
        Builder $query
    ): Builder {
        return $query->where(
            'estado',
            'en_curso'
        );
    }

    public function scopeFinalizados(
        Builder $query
    ): Builder {
        return $query->where(
            'estado',
            'finalizado'
        );
    }

    public function scopeBuscar(
        Builder $query,
        ?string $termino
    ): Builder {
        if (blank($termino)) {
            return $query;
        }

        $termino = trim($termino);

        return $query->where(
            function (Builder $subquery) use ($termino) {
                $subquery
                    ->where(
                        'codigo',
                        'like',
                        "%{$termino}%"
                    )
                    ->orWhere(
                        'nombre',
                        'like',
                        "%{$termino}%"
                    )
                    ->orWhere(
                        'observaciones',
                        'like',
                        "%{$termino}%"
                    );
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    public function getMatriculaAbiertaAttribute(): bool
    {
        $hoy = now()->startOfDay();

        if (
            !$this->fecha_inicio_matricula ||
            !$this->fecha_fin_matricula
        ) {
            return false;
        }

        return $hoy->between(
            $this->fecha_inicio_matricula,
            $this->fecha_fin_matricula
        );
    }

    public function getEnCursoAttribute(): bool
    {
        $hoy = now()->startOfDay();

        if (
            !$this->fecha_inicio ||
            !$this->fecha_fin
        ) {
            return false;
        }

        return $hoy->between(
            $this->fecha_inicio,
            $this->fecha_fin
        );
    }

    public function getCargaCalificacionesAbiertaAttribute(): bool
    {
        $ahora = now();

        if (
            !$this->calificaciones_desde ||
            !$this->calificaciones_hasta
        ) {
            return false;
        }

        return $ahora->between(
            $this->calificaciones_desde,
            $this->calificaciones_hasta
        );
    }
}
