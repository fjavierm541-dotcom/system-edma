<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_foros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_contenido_id');
            $table->dateTime('disponible_desde')->nullable();
            $table->dateTime('cierre_at')->nullable();
            $table->timestamps();

            $table->unique('aula_contenido_id', 'uq_c40_01');
            $table->index('cierre_at', 'ix_c40_01');

            $table->foreign('aula_contenido_id', 'fk_c40_01')
                ->references('id')->on('aula_contenidos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_foros
            ADD CONSTRAINT ck_c40_fechas CHECK (
                disponible_desde IS NULL OR cierre_at IS NULL OR disponible_desde <= cierre_at
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_foros');
    }
};
