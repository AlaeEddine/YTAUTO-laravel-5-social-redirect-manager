<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metriques plateforme recuperees via les connecteurs qui declarent la
 * capacite read_metrics (voir capacites par plateforme dans
 * docs/API_CAPABILITY_MATRIX.md). Pas de fabrication : champs null si non
 * disponibles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_platform_metrics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id')->index();
            $table->string('platform', 20)->index();
            $table->date('captured_on')->index();
            $table->unsignedBigInteger('impressions')->nullable();
            $table->unsignedBigInteger('reactions')->nullable();
            $table->unsignedBigInteger('comments')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->json('raw')->nullable();   // donnees brutes selectivement conservables
            $table->timestamps();

            $table->unique(['post_id', 'captured_on']);
        });

        // Etat cle/valeur (curseurs, verrous, compteurs).
        Schema::create('l5_state', function (Blueprint $table) {
            $table->id();
            $table->string('key', 190)->unique();
            $table->text('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        // Parametres metier editables depuis le dashboard.
        Schema::create('l5_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 190)->unique();
            $table->json('value')->nullable();
            $table->string('type', 32)->default('string');
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        // Journal des evenements OAuth / connecteurs (hors posts).
        Schema::create('l5_api_events', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 64)->index();   // oauth.facebook | connector.tiktok | ...
            $table->string('event', 64);
            $table->unsignedInteger('http_status')->nullable();
            $table->text('context')->nullable();    // expurge des secrets
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_api_events');
        Schema::dropIfExists('l5_settings');
        Schema::dropIfExists('l5_state');
        Schema::dropIfExists('l5_platform_metrics');
    }
};
