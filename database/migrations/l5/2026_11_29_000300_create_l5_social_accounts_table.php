<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comptes sociaux connectes (centre OAuth L5). Tokens chiffres. Plusieurs
 * comptes par plateforme possibles. Verification des capacites reelles au
 * moment de la connexion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_social_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20)->index();        // facebook | instagram | tiktok | linkedin
            $table->string('label', 120)->nullable();       // nom affiche (ex: Page FR Emploi)
            $table->string('external_id', 190)->nullable()->index(); // id page/compte externe
            $table->string('locale', 8)->nullable()->index(); // fr | ar (cible linguistique)
            $table->string('author_urn', 255)->nullable();   // ex LinkedIn : urn:li:organization:123
            $table->text('access_token')->nullable();       // CHIFFRE
            $table->text('refresh_token')->nullable();       // CHIFFRE
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('refresh_expires_at')->nullable();
            $table->json('scopes_granted')->nullable();
            $table->json('capabilities')->nullable();       // capacites constatees a la connexion
            $table->string('status', 20)->default('connected')->index();
            // connected | expired | revoked | error | disabled
            $table->text('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_publish_at')->nullable();
            $table->unsignedInteger('publish_count_today')->default(0);
            $table->string('publish_count_date', 10)->nullable();
            $table->timestamps();

            $table->unique(['platform', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_social_accounts');
    }
};
