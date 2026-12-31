<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // En Laravel 10 la gramática MySQL traduce binary() a BLOB.
        DB::statement(<<<'SQL'
            CREATE TABLE `vinculos_sesion` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `huella_sesion` BINARY(32) NOT NULL,
                `expira_en` DATETIME(6) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_vs_huella` (`huella_sesion`),
                KEY `idx_vs_expira` (`expira_en`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE `vinculos_sesion`');
    }
};
