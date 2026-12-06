<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            // Тип сделки (Продажа / Аренда)
            $table->string('search_deal_type', 50)
                ->virtualAs('properties->>"$.deal_type"')
                ->nullable()
                ->after('search_gender');

            // Тип недвижимости (Квартира / Дом / Участок...)
            $table->string('search_property_type', 50)
                ->virtualAs('properties->>"$.property_type"')
                ->nullable()
                ->after('search_deal_type');

            // Площадь в м² (число с плавающей точкой, ->)
            $table->decimal('search_area', 8, 2)
                ->virtualAs('properties->"$.area"')
                ->nullable()
                ->after('search_property_type');

            // Этаж (целое число, ->)
            $table->integer('search_floor')
                ->virtualAs('properties->"$.floor"')
                ->nullable()
                ->after('search_area');

            $table->index('search_deal_type', 'listings_deal_type_index');
            $table->index('search_property_type', 'listings_property_type_index');
            $table->index('search_area', 'listings_area_index');
            $table->index('search_floor', 'listings_floor_index');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex('listings_deal_type_index');
            $table->dropIndex('listings_property_type_index');
            $table->dropIndex('listings_area_index');
            $table->dropIndex('listings_floor_index');

            $table->dropColumn([
                'search_deal_type',
                'search_property_type',
                'search_area',
                'search_floor',
            ]);
        });
    }
};