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
            $table->string('project_category', 100)->default('Agri')->change();
        });
    }

    public function down(): void
    {
        if (DB::table('leads')->whereRaw('LENGTH(project_category) > 20')->exists()) {
            throw new RuntimeException('Project categories longer than 20 characters must be shortened before rolling back.');
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->string('project_category', 20)->default('Agri')->change();
        });
    }
};
