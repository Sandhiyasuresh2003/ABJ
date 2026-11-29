<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('brochure_path')->nullable();
            $table->text('land_details')->nullable();
            $table->string('location', 500)->nullable();
            $table->text('price_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['brochure_path', 'land_details', 'location', 'price_details']);
        });
    }
};
