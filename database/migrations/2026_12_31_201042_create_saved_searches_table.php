<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('search', 100)->nullable();
            $table->string('location', 100)->nullable();
            $table->string('category', 100)->nullable();
            $table->boolean('alerts_enabled')->default(false);
            $table->timestamp('last_checked_at', 6);
            $table->timestamps();
            $table->index(['alerts_enabled', 'last_checked_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_searches');
    }
};
