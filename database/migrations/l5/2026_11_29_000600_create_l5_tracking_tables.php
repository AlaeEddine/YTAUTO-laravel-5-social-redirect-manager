<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracking des redirections : l5_tracking_links (tokens) + l5_tracking_clicks
 * (evenements). Destination TOUJOURS issue de la DB (jamais de l'entree
 * utilisateur) => aucune redirection ouverte. IP hashee (SHA-256 tronque),
 * aucune donnee personnelle stockee en clair.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_tracking_links', function (Blueprint $table) {
            $table->id();
            $table->string('token', 32)->unique();
            $table->unsignedBigInteger('post_id')->nullable()->index();
            $table->unsignedBigInteger('campaign_id')->index();
            $table->unsignedBigInteger('account_id')->nullable()->index();
            $table->string('platform', 20)->index();
            $table->string('kind', 20)->default('post');   // post | profile | landing
            $table->string('destination_url', 500);         // URL YouTube verifiee en DB
            $table->boolean('is_active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('l5_tracking_clicks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tracking_link_id')->index();
            $table->unsignedBigInteger('campaign_id')->index();
            $table->unsignedBigInteger('post_id')->nullable()->index();
            $table->string('platform', 20)->nullable()->index();
            $table->timestamp('clicked_at')->useCurrent()->index();
            $table->string('ip_hash', 24)->nullable();      // SHA-256 tronque (pas d'IP claire)
            $table->string('ua_hash', 24)->nullable();
            $table->string('referer_host', 190)->nullable();
            // Deduplication par (lien + ip_hash + jour) : unicite de clics.
            $table->string('dedup_key', 64)->unique();
            $table->boolean('is_unique')->default(true);
        });

        Schema::create('l5_landing_views', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 8)->index();
            $table->string('source', 40)->nullable()->index(); // bio | qr | direct
            $table->timestamp('viewed_at')->useCurrent();
            $table->string('ip_hash', 24)->nullable();
            $table->string('dedup_key', 64)->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_landing_views');
        Schema::dropIfExists('l5_tracking_clicks');
        Schema::dropIfExists('l5_tracking_links');
    }
};
