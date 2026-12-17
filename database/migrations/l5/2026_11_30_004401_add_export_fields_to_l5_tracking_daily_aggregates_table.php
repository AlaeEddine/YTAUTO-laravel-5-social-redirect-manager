<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive export tracking for L5->L6 attribution. No raw click mutation. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('l5_tracking_daily_aggregates', function (Blueprint $table) {
            if (! Schema::hasColumn('l5_tracking_daily_aggregates', 'export_status')) {
                $table->string('export_status', 24)->default('pending')->index()->after('provenance'); // pending|sent|failed
            }
            if (! Schema::hasColumn('l5_tracking_daily_aggregates', 'exported_at')) {
                $table->timestamp('exported_at')->nullable()->after('export_status');
            }
            if (! Schema::hasColumn('l5_tracking_daily_aggregates', 'export_attempts')) {
                $table->unsignedInteger('export_attempts')->default(0)->after('exported_at');
            }
            if (! Schema::hasColumn('l5_tracking_daily_aggregates', 'last_export_error')) {
                $table->text('last_export_error')->nullable()->after('export_attempts');
            }
            if (! Schema::hasColumn('l5_tracking_daily_aggregates', 'l6_dedupe_key')) {
                $table->string('l6_dedupe_key', 191)->nullable()->index()->after('last_export_error');
            }
        });
    }

    public function down(): void
    {
        Schema::table('l5_tracking_daily_aggregates', function (Blueprint $table) {
            foreach (['l6_dedupe_key', 'last_export_error', 'export_attempts', 'exported_at', 'export_status'] as $col) {
                if (Schema::hasColumn('l5_tracking_daily_aggregates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
