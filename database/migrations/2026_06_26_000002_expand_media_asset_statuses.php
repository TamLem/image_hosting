<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(
            "ALTER TABLE media_assets MODIFY status ENUM('pending', 'uploading', 'uploaded', 'processing', 'ready', 'failed', 'deleted') NOT NULL DEFAULT 'pending'",
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(
            "ALTER TABLE media_assets MODIFY status ENUM('pending', 'uploading', 'ready', 'failed', 'deleted') NOT NULL DEFAULT 'pending'",
        );
    }
};
