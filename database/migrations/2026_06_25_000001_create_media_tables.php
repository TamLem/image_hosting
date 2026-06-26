<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variants', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 100)->unique();
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->enum('fit', ['cover', 'contain']);
            $table->string('crop_position', 30)->default('center');
            $table->boolean('allow_upscale')->default(false);
            $table->unsignedTinyInteger('webp_quality')->default(82);
            $table->boolean('preserve_transparency')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('enabled')->default(true)->index();
            $table->timestamp('retired_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('api_clients', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 120);
            $table->string('client_id', 120)->unique();
            $table->char('secret_hash', 64)->unique();
            $table->boolean('enabled')->default(true)->index();
            $table->timestamp('last_used_at')->nullable();
            $table->unsignedBigInteger('request_count')->default(0);
            $table->timestamps();
        });

        Schema::create('media_assets', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('owner_user_id')->index();
            $table->json('variant_snapshot');
            $table->enum('status', ['pending', 'uploading', 'uploaded', 'processing', 'ready', 'failed', 'deleted'])->default('pending');
            $table->string('original_filename')->nullable();
            $table->string('detected_media_type')->nullable();
            $table->unsignedInteger('source_width')->nullable();
            $table->unsignedInteger('source_height')->nullable();
            $table->unsignedBigInteger('source_bytes')->nullable();
            $table->char('source_checksum', 64)->nullable();
            $table->string('source_storage_path')->nullable();
            $table->string('public_base_path')->nullable();
            $table->string('failure_code', 100)->nullable();
            $table->text('failure_detail')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['owner_user_id', 'status']);
        });

        Schema::create('media_asset_variants', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->string('variant_name', 100);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedBigInteger('bytes');
            $table->char('checksum', 64);
            $table->string('storage_path');
            $table->string('public_url_path');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['asset_id', 'variant_name']);
        });

        Schema::create('media_upload_intents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('asset_id')->unique()->constrained('media_assets')->cascadeOnDelete();
            $table->string('owner_user_id');
            $table->string('service_client_id');
            $table->string('idempotency_key', 160);
            $table->json('variant_snapshot');
            $table->char('upload_token_hash', 64)->unique();
            $table->string('declared_filename')->nullable();
            $table->string('declared_media_type')->nullable();
            $table->unsignedBigInteger('declared_bytes')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['expires_at', 'used_at']);
            $table->unique(['service_client_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_upload_intents');
        Schema::dropIfExists('media_asset_variants');
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('api_clients');
        Schema::dropIfExists('variants');
    }
};
