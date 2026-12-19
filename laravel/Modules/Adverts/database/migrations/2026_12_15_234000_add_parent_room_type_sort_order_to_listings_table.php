<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->foreignId('parent_id')
                ->nullable()
                ->after('id')
                ->constrained('listings')
                ->cascadeOnDelete();

            $table->foreignId('room_type_id')
                ->nullable()
                ->after('ads_category_id')
                ->constrained('room_types')
                ->nullOnDelete();

            $table->unsignedSmallInteger('sort_order')
                ->default(0)
                ->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropConstrainedForeignId('room_type_id');
            $table->dropColumn('sort_order');
        });
    }
};
