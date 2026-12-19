<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_foro_participaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_foro_id');
            $table->foreignId('autor_id');
            $table->foreignId('matricula_id')->nullable();
            $table->foreignId('participacion_padre_id')->nullable();
            $table->text('contenido');
            $table->string('estado', 20)->default('visible');
            $table->dateTime('editada_at')->nullable();
            $table->timestamps();

            $table->index(['aula_foro_id', 'estado', 'created_at'], 'ix_c41_01');
            $table->index(['participacion_padre_id', 'estado', 'created_at'], 'ix_c41_02');
            $table->index(['autor_id', 'aula_foro_id'], 'ix_c41_03');
            $table->index('matricula_id', 'ix_fk_c41_03');

            $table->foreign('aula_foro_id', 'fk_c41_01')
                ->references('id')->on('aula_foros')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('autor_id', 'fk_c41_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('matricula_id', 'fk_c41_03')
                ->references('id')->on('matriculas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('participacion_padre_id', 'fk_c41_04')
                ->references('id')->on('aula_foro_participaciones')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_foro_participaciones
            ADD CONSTRAINT ck_c41_estado CHECK (
                estado IN ('visible', 'oculta', 'retirada')
            ),
            ADD CONSTRAINT ck_c41_contenido CHECK (
                CHAR_LENGTH(TRIM(contenido)) > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_foro_participaciones');
    }
};
