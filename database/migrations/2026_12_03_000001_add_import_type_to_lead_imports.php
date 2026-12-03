<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_imports', function (Blueprint $table) {
            $table->string('import_type', 10)->default('new')->after('uploaded_by');
        });
    }

    public function down(): void
    {
        Schema::table('lead_imports', function (Blueprint $table) {
            $table->dropColumn('import_type');
        });
    }
};
