<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('lead_name', 150)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('leads')->whereNull('lead_name')->update(['lead_name' => '']);

        Schema::table('leads', function (Blueprint $table) {
            $table->string('lead_name', 150)->nullable(false)->change();
        });
    }
};
