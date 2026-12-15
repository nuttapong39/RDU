<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * System admins (CONTEXT.md "ผู้ดูแลระบบ", ADR 0006): HOSxP usernames chosen in the setup wizard. They replace
 * SETTINGS_ADMIN_USERNAMES in .env, which needed a hand edit and a config:cache.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_admins', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();   // stored lower-case, matches HOSxP officer_login_name
            $table->string('name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_admins');
    }
};
