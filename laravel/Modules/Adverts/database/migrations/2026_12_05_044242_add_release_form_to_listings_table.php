<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->string('search_release_form', 100)
                ->virtualAs('properties->>"$.release_form"')
                ->nullable()
                ->after('search_model');

            $table->index('search_release_form', 'listings_release_form_index');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex('listings_release_form_index');
            $table->dropColumn('search_release_form');
        });
    }
};