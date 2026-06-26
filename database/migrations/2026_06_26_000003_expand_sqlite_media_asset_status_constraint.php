<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $this->rebuildMediaAssetsTable(
            "'pending', 'uploading', 'uploaded', 'processing', 'ready', 'failed', 'deleted'",
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::table('media_assets')
            ->whereIn('status', ['uploaded', 'processing'])
            ->update(['status' => 'failed']);

        $this->rebuildMediaAssetsTable(
            "'pending', 'uploading', 'ready', 'failed', 'deleted'",
        );
    }

    private function rebuildMediaAssetsTable(string $allowedStatuses): void
    {
        DB::statement('PRAGMA foreign_keys=OFF');

        try {
            DB::statement(<<<SQL
                CREATE TABLE media_assets_new (
                    id varchar NOT NULL,
                    owner_user_id varchar NOT NULL,
                    variant_snapshot text NOT NULL,
                    status varchar CHECK (status in ({$allowedStatuses})) NOT NULL DEFAULT 'pending',
                    original_filename varchar,
                    detected_media_type varchar,
                    source_width integer,
                    source_height integer,
                    source_bytes integer,
                    source_checksum varchar,
                    source_storage_path varchar,
                    public_base_path varchar,
                    failure_code varchar,
                    failure_detail text,
                    ready_at datetime,
                    deleted_at datetime,
                    created_at datetime,
                    updated_at datetime,
                    PRIMARY KEY (id)
                )
            SQL);

            DB::statement(<<<'SQL'
                INSERT INTO media_assets_new (
                    id,
                    owner_user_id,
                    variant_snapshot,
                    status,
                    original_filename,
                    detected_media_type,
                    source_width,
                    source_height,
                    source_bytes,
                    source_checksum,
                    source_storage_path,
                    public_base_path,
                    failure_code,
                    failure_detail,
                    ready_at,
                    deleted_at,
                    created_at,
                    updated_at
                )
                SELECT
                    id,
                    owner_user_id,
                    variant_snapshot,
                    status,
                    original_filename,
                    detected_media_type,
                    source_width,
                    source_height,
                    source_bytes,
                    source_checksum,
                    source_storage_path,
                    public_base_path,
                    failure_code,
                    failure_detail,
                    ready_at,
                    deleted_at,
                    created_at,
                    updated_at
                FROM media_assets
            SQL);

            DB::statement('DROP TABLE media_assets');
            DB::statement('ALTER TABLE media_assets_new RENAME TO media_assets');
            DB::statement('CREATE INDEX media_assets_status_created_at_index ON media_assets (status, created_at)');
            DB::statement('CREATE INDEX media_assets_owner_user_id_status_index ON media_assets (owner_user_id, status)');
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }
};
