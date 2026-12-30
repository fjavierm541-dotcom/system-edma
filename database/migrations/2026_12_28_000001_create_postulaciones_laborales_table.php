<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('postulaciones_laborales', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('nombres', 100);
            $table->string('apellidos', 100);
            $table->foreignId('pais_nacionalidad_id');
            $table->string('tipo_documento', 30);
            $table->string('numero_documento', 50);
            $table->string('correo_electronico', 150);
            $table->string('telefono', 30);
            $table->string('area_interes', 150)->nullable();
            $table->string('cv_disco', 50);
            $table->string('cv_ruta_archivo', 500);
            $table->string('cv_nombre_original', 255);
            $table->string('cv_mime_type', 100);
            $table->unsignedBigInteger('cv_tamano_bytes');
            $table->boolean('consentimiento_aceptado');
            $table->dateTime('consentimiento_aceptado_at');
            $table->string('version_consentimiento', 30);
            $table->string('estado', 20)->default('recibido');
            $table->text('observaciones_administracion')->nullable();
            $table->foreignId('revisada_por')->nullable();
            $table->timestamp('revisada_at')->nullable();
            $table->timestamps();

            $table->unique(['pais_nacionalidad_id', 'tipo_documento', 'numero_documento'], 'uq_pl_documento');
            $table->unique(['cv_disco', 'cv_ruta_archivo'], 'uq_pl_cv');
            $table->index(['estado', 'created_at'], 'ix_pl_estado_fecha');
            $table->index(['apellidos', 'nombres'], 'ix_pl_nombre');
            $table->index('correo_electronico', 'ix_pl_correo');
            $table->index('revisada_por', 'ix_pl_revisor');

            $table->foreign('pais_nacionalidad_id', 'fk_pl_pais')
                ->references('id')->on('paises')
                ->restrictOnDelete()->cascadeOnUpdate();

            // MySQL exige omitir las acciones referenciales por el CHECK de revisión.
            $table->foreign('revisada_por', 'fk_pl_revisor')->references('id')->on('users');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE postulaciones_laborales
            ADD CONSTRAINT ck_pl_documento CHECK (CAST(tipo_documento AS BINARY) IN ('dni', 'pasaporte')),
            ADD CONSTRAINT ck_pl_estado CHECK (CAST(estado AS BINARY) IN ('recibido', 'en_revision', 'de_interes', 'archivado')),
            ADD CONSTRAINT ck_pl_consentimiento CHECK (consentimiento_aceptado = 1),
            ADD CONSTRAINT ck_pl_mime CHECK (CAST(cv_mime_type AS BINARY) = 'application/pdf'),
            ADD CONSTRAINT ck_pl_tamano CHECK (cv_tamano_bytes BETWEEN 1 AND 5242880),
            ADD CONSTRAINT ck_pl_revision CHECK (
                (revisada_por IS NULL AND revisada_at IS NULL)
                OR (revisada_por IS NOT NULL AND revisada_at IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('postulaciones_laborales');
    }
};
