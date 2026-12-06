<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            // Бренд / Марка (строка, используем ->>)
            $table->string('search_brand', 100)
                ->virtualAs('properties->>"$.brand"')
                ->nullable()
                ->after('search_release_form');

            // Состояние (строка, используем ->>)
            $table->string('search_condition', 100)
                ->virtualAs('properties->>"$.condition"')
                ->nullable()
                ->after('search_brand');

            // Оперативная память в ГБ (число, используем ->)
            $table->integer('search_ram')
                ->virtualAs('properties->"$.ram"')
                ->nullable()
                ->after('search_condition');

            $table->index('search_brand', 'listings_brand_index');
            $table->index('search_condition', 'listings_condition_index');
            $table->index('search_ram', 'listings_ram_index');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex('listings_brand_index');
            $table->dropIndex('listings_condition_index');
            $table->dropIndex('listings_ram_index');

            $table->dropColumn([
                'search_brand',
                'search_condition',
                'search_ram',
            ]);
        });
    }
};