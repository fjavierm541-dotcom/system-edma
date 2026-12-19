<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_tarea_entrega_versiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_tarea_entrega_id');
            $table->unsignedInteger('numero_intento');
            $table->string('estado', 20)->default('borrador');
            $table->longText('contenido_texto')->nullable();
            $table->dateTime('enviada_at')->nullable();
            $table->dateTime('fecha_limite_aplicada')->nullable();
            $table->decimal('puntos_obtenidos', 10, 2)->nullable();
            $table->text('retroalimentacion')->nullable();
            $table->foreignId('calificada_por')->nullable();
            $table->dateTime('calificada_at')->nullable();
            $table->foreignId('devuelta_por')->nullable();
            $table->dateTime('devuelta_at')->nullable();
            $table->text('motivo_devolucion')->nullable();
            $table->timestamps();

            $table->unique(['aula_tarea_entrega_id', 'numero_intento'], 'uq_c17_01');
            $table->index(['aula_tarea_entrega_id', 'estado'], 'ix_c17_01');
            $table->index('enviada_at', 'ix_c17_02');
            $table->index('calificada_por', 'ix_fk_c17_02');
            $table->index('devuelta_por', 'ix_fk_c17_03');

            $table->foreign('aula_tarea_entrega_id', 'fk_c17_01')
                ->references('id')->on('aula_tarea_entregas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('calificada_por', 'fk_c17_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('devuelta_por', 'fk_c17_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_tarea_entrega_versiones
            ADD CONSTRAINT ck_c17_intento CHECK (
                numero_intento > 0
            ),
            ADD CONSTRAINT ck_c17_estado CHECK (
                estado IN ('borrador', 'enviada')
            ),
            ADD CONSTRAINT ck_c17_puntos CHECK (
                puntos_obtenidos IS NULL OR puntos_obtenidos >= 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_tarea_entrega_versiones');
    }
};
