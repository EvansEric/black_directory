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
        Schema::create('user_business_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('share_token', 64)->nullable()->unique();
            $table->timestamps();
        });
        Schema::create('user_business_collection_items', function (Blueprint $table) {
            $table->foreignId('user_business_collection_id');
            $table->foreign('user_business_collection_id', 'ubci_collection_fk')
                ->references('id')->on('user_business_collections')->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_business_collection_id', 'business_id']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_business_collection_items');
        Schema::dropIfExists('user_business_collections');
    }
};
