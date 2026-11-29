<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campagnes L5 : une campagne par video publiee (idempotence par upload_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_campaigns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('upload_id')->unique(); // vers l4_uploads.id
            $table->unsignedBigInteger('video_id')->index();   // vers l5_videos.id
            $table->string('channel_code', 8)->index();
            $table->string('language', 10)->nullable();
            $table->string('status', 20)->default('active')->index();
            // active | paused | completed | cancelled
            $table->json('editorial_context')->nullable(); // donnees reellement resolues de l'offre (jamais inventees)
            $table->timestamp('offer_resolved_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_campaigns');
    }
};
