<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            // Тип кожи (строка, ->>)
            $table->string('search_skin_type', 100)
                ->virtualAs('properties->>"$.skin_type"')
                ->nullable()
                ->after('search_ram');

            // Объём в мл (число, ->)
            $table->integer('search_volume')
                ->virtualAs('properties->"$.volume"')
                ->nullable()
                ->after('search_skin_type');

            // Для кого (строка, ->>)
            $table->string('search_gender', 50)
                ->virtualAs('properties->>"$.gender"')
                ->nullable()
                ->after('search_volume');

            $table->index('search_skin_type', 'listings_skin_type_index');
            $table->index('search_volume', 'listings_volume_index');
            $table->index('search_gender', 'listings_gender_index');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex('listings_skin_type_index');
            $table->dropIndex('listings_volume_index');
            $table->dropIndex('listings_gender_index');

            $table->dropColumn([
                'search_skin_type',
                'search_volume',
                'search_gender',
            ]);
        });
    }
};