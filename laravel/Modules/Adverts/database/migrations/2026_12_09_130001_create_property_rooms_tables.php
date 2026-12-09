<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('listing_property_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')
                ->constrained('listings')
                ->cascadeOnDelete();
            $table->foreignId('room_type_id')
                ->constrained('room_types')
                ->restrictOnDelete();
            $table->unsignedSmallInteger('num')->default(1);
            $table->unsignedSmallInteger('persons')->default(1)->index();
            $table->unsignedInteger('price')->default(0)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('listing_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_property_type_id')
                ->constrained('listing_property_types')
                ->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('num')->default(1);
            $table->unsignedSmallInteger('persons')->default(1)->index();
            $table->unsignedInteger('price')->default(0)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_rooms');
        Schema::dropIfExists('listing_property_types');
        Schema::dropIfExists('room_types');
    }
};
