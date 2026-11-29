<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal des evenements de publication : requete/reponse expurgees de
 * secrets, statut HTTP, code d'erreur, diagnostic, tentatives.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_post_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id')->nullable()->index();
            $table->unsignedBigInteger('account_id')->nullable()->index();
            $table->string('event', 32);        // api_request | api_response | retry | error | verify
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->unsignedInteger('http_status')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->text('request_excerpt')->nullable();  // expurge des secrets
            $table->text('response_excerpt')->nullable(); // expurge des secrets
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['post_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l5_post_events');
    }
};
