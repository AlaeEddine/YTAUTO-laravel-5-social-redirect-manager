<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slots de publication L5 (scheduling PROPRE a L5, independant du planning
 * L4). Un slot cible une locale/plateforme et limite le nombre de posts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_publication_slots', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 8)->nullable();       // fr | ar | null = toutes
            $table->string('platform', 20)->nullable();    // null = toutes plateformes
            $table->unsignedTinyInteger('weekday');        // 0 = dimanche ... 6 = samedi
            $table->time('time_of_day');
            $table->unsignedSmallInteger('max_posts')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['locale', 'platform', 'weekday', 'time_of_day']);
            $table->index(['weekday', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_publication_slots');
    }
};
