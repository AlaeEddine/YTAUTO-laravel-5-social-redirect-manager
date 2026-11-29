<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Publications L5 : une ligne par (campagne, compte, variante). Idempotence
 * via idempotency_key unique ; statut "unconfirmed" pour les reponses perdues.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_social_posts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id')->index();
            $table->unsignedBigInteger('account_id')->index();
            $table->string('platform', 20)->index();
            $table->string('locale', 8)->nullable();
            $table->string('variant_tag', 32)->default('direct');
            $table->text('content_text');
            $table->string('link_type', 20)->default('direct');
            // tracking | direct | bio | landing
            $table->string('link_url', 500)->nullable();
            $table->string('status', 20)->default('draft')->index();
            // draft | scheduled | published | failed | unconfirmed | cancelled | skipped
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('published_at')->nullable();
            $table->string('external_id', 190)->nullable()->index();
            $table->string('permalink_url', 500)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->string('idempotency_key', 128)->unique();
            $table->timestamps();

            $table->unique(['campaign_id', 'account_id', 'variant_tag'], 'l5_post_campaign_account_variant_unique');
            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_social_posts');
    }
};
