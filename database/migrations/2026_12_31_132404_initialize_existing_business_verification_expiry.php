<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('businesses')
            ->where('is_verified', true)
            ->whereNull('verification_expires_at')
            ->update(['verification_expires_at' => now()->addYear()]);
    }

    public function down(): void
    {
        // Existing verification dates cannot be distinguished from subsequent renewals.
    }
};
