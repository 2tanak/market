<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_rooms', function (Blueprint $table) {
            $table->unsignedBigInteger('listing_id')->nullable()->after('id');
        });

        if (Schema::hasTable('listing_property_types') && Schema::hasColumn('listing_rooms', 'listing_property_type_id')) {
            DB::statement(
                'UPDATE listing_rooms r
                 JOIN listing_property_types pt ON pt.id = r.listing_property_type_id
                 SET r.listing_id = pt.listing_id'
            );
        }

        DB::table('listing_rooms')->whereNull('listing_id')->delete();

        Schema::table('listing_rooms', function (Blueprint $table) {
            $table->unsignedBigInteger('listing_id')->nullable(false)->change();
            $table->foreign('listing_id')
                ->references('id')
                ->on('listings')
                ->cascadeOnDelete();

            if (Schema::hasColumn('listing_rooms', 'listing_property_type_id')) {
                $table->dropConstrainedForeignId('listing_property_type_id');
            }
        });

        Schema::dropIfExists('listing_property_types');
    }

    public function down(): void
    {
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

        Schema::table('listing_rooms', function (Blueprint $table) {
            $table->foreignId('listing_property_type_id')
                ->nullable()
                ->after('id')
                ->constrained('listing_property_types')
                ->cascadeOnDelete();

            $table->dropConstrainedForeignId('listing_id');
        });
    }
};
