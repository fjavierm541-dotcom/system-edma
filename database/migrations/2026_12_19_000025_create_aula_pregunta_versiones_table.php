<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_pregunta_versiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_pregunta_id');
            $table->unsignedInteger('numero_version')->default(1);
            $table->string('tipo', 30);
            $table->longText('enunciado');
            $table->string('modo_calificacion', 20)->default('automatica');
            $table->boolean('distingue_mayusculas')->default(false);
            $table->string('url_externa', 2048)->nullable();
            $table->foreignId('creada_por');
            $table->dateTime('congelada_at')->nullable();
            $table->timestamps();

            $table->unique(['aula_pregunta_id', 'numero_version'], 'uq_c24_01');
            $table->index('creada_por', 'ix_fk_c24_02');

            $table->foreign('aula_pregunta_id', 'fk_c24_01')
                ->references('id')->on('aula_preguntas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('creada_por', 'fk_c24_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_pregunta_versiones
            ADD CONSTRAINT ck_c24_version CHECK (
                numero_version > 0
            ),
            ADD CONSTRAINT ck_c24_tipo_modo CHECK (
                (tipo IN ('seleccion_unica', 'seleccion_multiple', 'verdadero_falso') AND modo_calificacion = 'automatica')
                OR (tipo = 'respuesta_corta' AND modo_calificacion IN ('automatica', 'manual'))
                OR (tipo IN ('respuesta_abierta', 'entrega_archivo') AND modo_calificacion = 'manual')
            ),
            ADD CONSTRAINT ck_c24_mayusculas CHECK (
                distingue_mayusculas = 0 OR (distingue_mayusculas = 1 AND tipo = 'respuesta_corta' AND modo_calificacion = 'automatica')
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_pregunta_versiones');
    }
};
