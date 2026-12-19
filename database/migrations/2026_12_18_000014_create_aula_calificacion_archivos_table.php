<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_calificacion_archivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_calificacion_id');
            $table->foreignId('archivo_id');
            $table->string('titulo_visible', 255)->nullable();
            $table->unsignedInteger('orden')->default(1);
            $table->foreignId('agregado_por');
            $table->foreignId('retirado_por')->nullable();
            $table->dateTime('retirado_at')->nullable();
            $table->text('motivo_retiro')->nullable();
            $table->timestamps();

            $table->index(['aula_calificacion_id', 'retirado_at', 'orden'], 'ix_c13_01');
            $table->index('archivo_id', 'ix_fk_c13_02');
            $table->index('agregado_por', 'ix_fk_c13_03');
            $table->index('retirado_por', 'ix_fk_c13_04');

            $table->foreign('aula_calificacion_id', 'fk_c13_01')
                ->references('id')->on('aula_calificaciones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c13_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('agregado_por', 'fk_c13_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('retirado_por', 'fk_c13_04')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_calificacion_archivos
            ADD CONSTRAINT ck_c13_orden CHECK (
                orden > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_calificacion_archivos');
    }
};
