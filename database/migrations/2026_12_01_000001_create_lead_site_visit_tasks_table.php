<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_site_visit_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_to')->constrained('employees')->restrictOnDelete();
            $table->date('visit_date')->index();
            $table->string('status', 20)->default('assigned')->index();
            $table->text('details')->nullable();
            $table->text('outcome_notes')->nullable();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['lead_id', 'status', 'updated_at']);
            $table->index(['assigned_to', 'status', 'visit_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_site_visit_tasks');
    }
};
