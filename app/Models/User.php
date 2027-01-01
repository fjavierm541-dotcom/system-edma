<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    use \App\Models\Concerns\VersionaSeguridad;

    private const CAMPOS_SEGURIDAD = ['activo', 'password'];
    private const VERSION_SEGURIDAD = 'version_sesion';

    protected $fillable = [
        'persona_id',
        'username',
        'email',
        'password',
        'debe_cambiar_password',
        'activo',
        'ultimo_acceso_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'version_sesion',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'ultimo_acceso_at' => 'datetime',
        'debe_cambiar_password' => 'boolean',
        'activo' => 'boolean',
        'password' => 'hashed',
        'version_sesion' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function estudiante(): HasOneThrough
{
    return $this->hasOneThrough(
        Estudiante::class,
        Persona::class,
        'id',
        'persona_id',
        'persona_id',
        'id'
    );
}

    public function persona(): BelongsTo
    {
        return $this->belongsTo(
            Persona::class,
            'persona_id'
        );
    }

    public function postulacionesLaboralesRevisadas(): HasMany
    {
        return $this->hasMany(PostulacionLaboral::class, 'revisada_por');
    }

    public function contenidosAulaCreados(): HasMany
    {
        return $this->hasMany(AulaContenido::class, 'creado_por');
    }

    public function archivosAulaSubidos(): HasMany
    {
        return $this->hasMany(AulaArchivo::class, 'subido_por');
    }

    public function anunciosAulaCreados(): HasMany
    {
        return $this->hasMany(AulaAnuncio::class, 'creado_por');
    }

    public function anunciosAulaPublicados(): HasMany
    {
        return $this->hasMany(AulaAnuncio::class, 'publicado_por');
    }

    public function calificacionesAulaRegistradas(): HasMany
    {
        return $this->hasMany(AulaCalificacion::class, 'calificada_por');
    }

    public function calificacionesAulaPublicadas(): HasMany
    {
        return $this->hasMany(AulaCalificacion::class, 'publicada_por');
    }

    public function cambiosCalificacionesAula(): HasMany
    {
        return $this->hasMany(AulaHistorialCalificacion::class, 'cambiado_por');
    }

    public function archivosCalificacionAgregados(): HasMany
    {
        return $this->hasMany(AulaCalificacionArchivo::class, 'agregado_por');
    }

    public function archivosCalificacionRetirados(): HasMany
    {
        return $this->hasMany(AulaCalificacionArchivo::class, 'retirado_por');
    }

    public function versionesTareaCalificadas(): HasMany
    {
        return $this->hasMany(AulaTareaEntregaVersion::class, 'calificada_por');
    }

    public function versionesTareaDevueltas(): HasMany
    {
        return $this->hasMany(AulaTareaEntregaVersion::class, 'devuelta_por');
    }

    public function excepcionesTareaAutorizadas(): HasMany
    {
        return $this->hasMany(AulaTareaExcepcion::class, 'autorizado_por');
    }

    public function excepcionesTareaRevocadas(): HasMany
    {
        return $this->hasMany(AulaTareaExcepcion::class, 'revocado_por');
    }

    public function cambiosPuntuacionesTarea(): HasMany
    {
        return $this->hasMany(AulaTareaHistorialPuntuacion::class, 'cambiado_por');
    }

    public function evaluacionesResultadosLiberados(): HasMany
    {
        return $this->hasMany(AulaEvaluacion::class, 'resultados_liberados_por');
    }

    public function preguntasAulaCreadas(): HasMany
    {
        return $this->hasMany(AulaPregunta::class, 'creado_por');
    }

    public function versionesPreguntaCreadas(): HasMany
    {
        return $this->hasMany(AulaPreguntaVersion::class, 'creada_por');
    }

    public function preguntasIntentoCalificadas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionIntentoPregunta::class, 'calificada_por');
    }

    public function excepcionesEvaluacionAutorizadas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionExcepcion::class, 'autorizado_por');
    }

    public function excepcionesEvaluacionRevocadas(): HasMany
    {
        return $this->hasMany(AulaEvaluacionExcepcion::class, 'revocado_por');
    }

    public function cambiosRespuestasEvaluacion(): HasMany
    {
        return $this->hasMany(AulaEvaluacionHistorialRespuesta::class, 'cambiado_por');
    }

    public function sesionesAulaCreadas(): HasMany
    {
        return $this->hasMany(AulaSesionClase::class, 'creado_por');
    }

    public function sesionesAulaRegistradas(): HasMany
    {
        return $this->hasMany(AulaSesionClase::class, 'registrada_por');
    }

    public function sesionesAulaCanceladas(): HasMany
    {
        return $this->hasMany(AulaSesionClase::class, 'cancelada_por');
    }

    public function asistenciasAulaRegistradas(): HasMany
    {
        return $this->hasMany(AulaAsistencia::class, 'registrado_por');
    }

    public function cambiosAsistenciasAula(): HasMany
    {
        return $this->hasMany(AulaHistorialAsistencia::class, 'cambiado_por');
    }

    public function participacionesForo(): HasMany
    {
        return $this->hasMany(AulaForoParticipacion::class, 'autor_id');
    }

    public function cambiosParticipacionesForo(): HasMany
    {
        return $this->hasMany(AulaForoHistorialParticipacion::class, 'cambiado_por');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Rol::class,
            'role_user',
            'user_id',
            'role_id'
        )->withTimestamps();
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    public function tieneRol(string $rol): bool
    {
        return $this->roles()
            ->where('nombre', $rol)
            ->exists();
    }

    public function tieneRolActivo(string $rol): bool
    {
        return $this->roles()
            ->where('nombre', $rol)
            ->where('roles.activo', true)
            ->exists();
    }
}
