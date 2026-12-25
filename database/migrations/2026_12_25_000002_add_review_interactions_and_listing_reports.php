<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_review_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->unique()->constrained('business_reviews')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('response');
            $table->timestamps();
        });

        Schema::create('business_review_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained('business_reviews')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('helpful');
            $table->timestamps();
            $table->unique(['review_id', 'user_id']);
        });

        Schema::create('listing_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason');
            $table->text('details')->nullable();
            $table->string('status')->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::table('review_verifications', function (Blueprint $table) {
            $table->text('admin_note')->nullable();
        });

    }

    public function down(): void
    {
        Schema::table('review_verifications', function (Blueprint $table) {
            $table->dropColumn('admin_note');
        });
        Schema::dropIfExists('listing_reports');
        Schema::dropIfExists('business_review_votes');
        Schema::dropIfExists('business_review_responses');
    }
};
