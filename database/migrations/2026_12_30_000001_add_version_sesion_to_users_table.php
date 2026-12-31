<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE `users`
                ADD COLUMN `version_sesion` BIGINT UNSIGNED NOT NULL DEFAULT 1,
                ADD CONSTRAINT `ck_users_version_sesion` CHECK (`version_sesion` >= 1)
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE `users`
                DROP CHECK `ck_users_version_sesion`,
                DROP COLUMN `version_sesion`
            SQL);
    }
};
