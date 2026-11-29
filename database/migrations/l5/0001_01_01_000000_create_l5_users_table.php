<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table des utilisateurs locaux L5 (prefixee l5_ ; jamais la table `users`
 * partagee de L1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l5_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('l5_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        // La methode down() existe par convention Laravel mais aucun rollback
        // ne sera execute sur la base partagee (regle absolue : uniquement des
        // migrations additives).
        Schema::dropIfExists('l5_password_reset_tokens');
        Schema::dropIfExists('l5_users');
    }
};
