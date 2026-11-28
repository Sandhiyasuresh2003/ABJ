<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('about_us_page_settings', function (Blueprint $table) {
            $table->string('map_location', 2048)->default('9.9229602,78.1490976');
        });
    }

    public function down(): void
    {
        Schema::table('about_us_page_settings', function (Blueprint $table) {
            $table->dropColumn('map_location');
        });
    }
};
