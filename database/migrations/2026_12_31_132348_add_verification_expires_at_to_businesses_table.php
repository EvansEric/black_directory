<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->timestamp('verification_expires_at')->nullable()->index();
            $table->timestamp('reverification_requested_at')->nullable()->index();
            $table->json('verification_checks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropIndex(['verification_expires_at']);
            $table->dropIndex(['reverification_requested_at']);
            $table->dropColumn(['verification_expires_at', 'reverification_requested_at', 'verification_checks']);
        });
    }
};
