<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_asistencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_sesion_clase_id');
            $table->foreignId('matricula_id');
            $table->string('estado', 25)->default('pendiente');
            $table->text('observaciones')->nullable();
            $table->foreignId('registrado_por')->nullable();
            $table->dateTime('registrado_at')->nullable();
            $table->timestamps();

            $table->unique(['aula_sesion_clase_id', 'matricula_id'], 'uq_c38_01');
            $table->index(['matricula_id', 'estado'], 'ix_c38_01');
            $table->index('registrado_por', 'ix_fk_c38_03');

            $table->foreign('aula_sesion_clase_id', 'fk_c38_01')
                ->references('id')->on('aula_sesiones_clase')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('matricula_id', 'fk_c38_02')
                ->references('id')->on('matriculas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('registrado_por', 'fk_c38_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_asistencias
            ADD CONSTRAINT ck_c38_estado CHECK (
                estado IN ('pendiente', 'presente', 'ausente', 'tardanza', 'ausente_justificada')
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_asistencias');
    }
};
