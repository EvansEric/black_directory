<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique();
            $table->boolean('is_claimed')->default(true);
            $table->string('claim_token', 64)->nullable()->unique();
            $table->string('perk_title')->nullable();
            $table->text('perk_description')->nullable();
        });

        DB::table('businesses')->orderBy('id')->each(function ($business): void {
            $base = Str::limit(Str::slug($business->name), 200, '');
            $base = $base === '' || ctype_digit($base) ? 'business-'.$base : $base;
            $slug = $base;
            $suffix = 2;
            while (DB::table('businesses')->where('slug', $slug)->exists()) {
                $slug = $base.'-'.$suffix++;
            }
            DB::table('businesses')->where('id', $business->id)->update(['slug' => $slug]);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->string('slug')->nullable(false)->change();
        });

        DB::table('businesses')->whereRaw('LOWER(city) = ?', ['sugarland'])->update(['city' => 'Sugar Land']);
        DB::table('businesses')->whereRaw('LOWER(location) = ?', ['sugarland, tx'])->update(['location' => 'Sugar Land, TX']);

        Schema::create('business_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('message');
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->unique(['business_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_claims');
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropUnique(['claim_token']);
            $table->dropColumn(['slug', 'is_claimed', 'claim_token', 'perk_title', 'perk_description']);
        });
    }
};
