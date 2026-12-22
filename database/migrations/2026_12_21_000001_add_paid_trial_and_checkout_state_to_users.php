<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('paid_trial_started_at')->nullable();
            $table->uuid('checkout_token')->nullable();
            $table->timestamp('checkout_expires_at')->nullable();
            $table->unsignedBigInteger('checkout_business_id')->nullable();
            $table->string('checkout_tier')->nullable();
            $table->string('checkout_cycle')->nullable();
            $table->string('checkout_session_id')->nullable();
            $table->text('checkout_session_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'paid_trial_started_at',
                'checkout_token',
                'checkout_expires_at',
                'checkout_business_id',
                'checkout_tier',
                'checkout_cycle',
                'checkout_session_id',
                'checkout_session_url',
            ]);
        });
    }
};
