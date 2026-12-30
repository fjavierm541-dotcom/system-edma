<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostulacionLaboral extends Model
{
    public const ESTADOS = [
        'recibido' => 'Recibido',
        'en_revision' => 'En revisión',
        'de_interes' => 'De interés',
        'archivado' => 'Archivado',
    ];

    public static function normalizarDocumento(string $numero): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', $numero));
    }

    protected $table = 'postulaciones_laborales';

    protected $fillable = [
        'nombres',
        'apellidos',
        'pais_nacionalidad_id',
        'tipo_documento',
        'numero_documento',
        'correo_electronico',
        'telefono',
        'area_interes',
    ];

    protected $hidden = [
        'numero_documento',
        'correo_electronico',
        'telefono',
        'cv_disco',
        'cv_ruta_archivo',
        'cv_nombre_original',
        'cv_mime_type',
        'cv_tamano_bytes',
        'consentimiento_aceptado',
        'consentimiento_aceptado_at',
        'version_consentimiento',
        'observaciones_administracion',
        'revisada_por',
        'revisada_at',
        'revisadaPor',
    ];

    protected $casts = [
        'pais_nacionalidad_id' => 'integer',
        'cv_tamano_bytes' => 'integer',
        'consentimiento_aceptado' => 'boolean',
        'consentimiento_aceptado_at' => 'datetime',
        'revisada_por' => 'integer',
        'revisada_at' => 'datetime',
    ];

    public function paisNacionalidad(): BelongsTo
    {
        return $this->belongsTo(Pais::class, 'pais_nacionalidad_id');
    }

    public function revisadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisada_por');
    }
}
