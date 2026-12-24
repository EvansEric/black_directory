<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_verifications', function (Blueprint $table) {
            $table->unsignedTinyInteger('draft_rating')->nullable()->after('evidence_type');
            $table->text('draft_comment')->nullable()->after('draft_rating');
        });
    }

    public function down(): void
    {
        Schema::table('review_verifications', function (Blueprint $table) {
            $table->dropColumn(['draft_rating', 'draft_comment']);
        });
    }
};
