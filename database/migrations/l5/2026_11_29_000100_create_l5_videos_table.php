<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des publications YouTube detectees chez L4 (reference + cache leger
 * de resolution). Ce n'est PAS une copie de l4_uploads : la source de verite
 * reste l4_uploads ; cette table conserve l'etat de detection de L5 et la
 * resolution d'URL pour ses propres traitements idempotents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_videos', function (Blueprint $table) {
            $table->id();
            // Reference logique vers l4_uploads.id (pas de FK : couche L4 en
            // lecture seule, on ne lui impose aucune contrainte).
            $table->unsignedBigInteger('upload_id')->unique();
            $table->unsignedBigInteger('narration_job_id')->nullable()->index();
            $table->string('channel_code', 8)->index();      // fr | ar (issu de l4_channels)
            $table->string('language', 10)->nullable();
            $table->string('youtube_video_id', 64)->nullable()->index();
            $table->string('youtube_url', 500)->nullable();
            $table->string('title')->nullable();
            $table->string('thumbnail_path', 500)->nullable(); // chemin miniature L3/L4 (reutilisation)
            $table->string('resolution_status', 20)->default('pending')->index();
            // pending | resolved | awaiting_url | failed
            $table->unsignedSmallInteger('resolution_attempts')->default(0);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->json('meta')->nullable(); // cache leger (privacy, published_at, tags...)
            $table->timestamps();

            $table->index(['resolution_status', 'last_checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_videos');
    }
};
