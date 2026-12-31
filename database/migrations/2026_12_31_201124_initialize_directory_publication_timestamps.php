<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('businesses')
            ->where(fn ($query) => $query->where('is_verified', true)->orWhere('is_seeded', true))
            ->update(['directory_published_at' => DB::raw('created_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('businesses')->update(['directory_published_at' => null]);
    }
};
