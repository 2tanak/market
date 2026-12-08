<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feature_category_id')
                ->constrained('feature_categories')
                ->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('picture')->nullable();
            $table->boolean('in_card')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('feature_listing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')
                ->constrained('listings')
                ->cascadeOnDelete();
            $table->foreignId('feature_id')
                ->constrained('features')
                ->cascadeOnDelete();
            $table->unique(['listing_id', 'feature_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_listing');
        Schema::dropIfExists('features');
        Schema::dropIfExists('feature_categories');
    }
};
