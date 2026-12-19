<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            if (Schema::hasColumn('listings', 'search_rooms')) {
                $table->dropIndex('listings_rooms_index');
                $table->dropColumn('search_rooms');
            }

            if (Schema::hasColumn('listings', 'search_property_type')) {
                $table->dropIndex('listings_property_type_index');
                $table->dropColumn('search_property_type');
            }
        });

        // Отвязываем устаревшие динамические атрибуты rooms и property_type от категории «Недвижимость» (id = 3)
        if (Schema::hasTable('attributes') && Schema::hasTable('attribute_category')) {
            $attrIds = DB::table('attributes')
                ->whereIn('slug', ['rooms', 'property_type'])
                ->pluck('id');

            if ($attrIds->isNotEmpty()) {
                DB::table('attribute_category')
                    ->where('ads_category_id', 3)
                    ->whereIn('attribute_id', $attrIds)
                    ->delete();
            }
        }
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            if (! Schema::hasColumn('listings', 'search_rooms')) {
                $table->integer('search_rooms')
                    ->virtualAs('properties->"$.rooms"')
                    ->nullable();
                $table->index('search_rooms', 'listings_rooms_index');
            }

            if (! Schema::hasColumn('listings', 'search_property_type')) {
                $table->string('search_property_type', 50)
                    ->virtualAs('properties->>"$.property_type"')
                    ->nullable();
                $table->index('search_property_type', 'listings_property_type_index');
            }
        });
    }
};
