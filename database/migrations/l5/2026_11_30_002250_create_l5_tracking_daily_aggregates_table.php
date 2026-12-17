<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive aggregation table. Raw l5_tracking_clicks remain source of truth.
 * Idempotent upsert key: (metric_date, campaign_id, post_id, platform, metric_type, source).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_tracking_daily_aggregates', function (Blueprint $table) {
            $table->id();
            $table->date('metric_date')->index();
            $table->unsignedBigInteger('campaign_id')->index();
            $table->unsignedBigInteger('post_id')->nullable()->index();
            $table->string('platform', 32)->index();
            $table->string('metric_type', 64)->index(); // l5.redirect.clicks
            $table->string('source', 32)->default('l5_tracking')->index();
            $table->unsignedBigInteger('raw_count')->default(0);
            $table->unsignedBigInteger('unique_count')->default(0);
            $table->timestamp('computed_at')->nullable();
            $table->json('provenance')->nullable();
            $table->timestamps();

            $table->unique(['metric_date', 'campaign_id', 'post_id', 'platform', 'metric_type', 'source'], 'l5_tracking_daily_agg_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_tracking_daily_aggregates');
    }
};
