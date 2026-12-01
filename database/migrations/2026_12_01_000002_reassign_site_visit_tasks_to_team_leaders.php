<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_site_visit_tasks', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->index(['employee_id', 'status', 'visit_date']);
        });

        DB::table('lead_site_visit_tasks')->orderBy('id')->chunkById(100, function ($tasks): void {
            foreach ($tasks as $task) {
                $email = DB::table('employees')->where('id', $task->assigned_to)->value('email');
                $requesterId = $email ? DB::table('users')->where('email', $email)->value('id') : null;

                DB::table('lead_site_visit_tasks')->where('id', $task->id)->update([
                    'employee_id' => $task->assigned_to,
                    'requested_by' => $requesterId,
                    'status' => $task->status === 'done' ? 'success' : $task->status,
                ]);
            }
        });

        Schema::table('lead_site_visit_tasks', function (Blueprint $table) {
            $table->dropForeign(['assigned_to']);
        });

        DB::table('lead_site_visit_tasks')->update([
            'assigned_to' => DB::raw('assigned_by'),
        ]);

        Schema::table('lead_site_visit_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_by');
            $table->foreign('assigned_to')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lead_site_visit_tasks', function (Blueprint $table) {
            $table->dropForeign(['assigned_to']);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        DB::table('lead_site_visit_tasks')->update([
            'assigned_by' => DB::raw('assigned_to'),
            'assigned_to' => DB::raw('employee_id'),
            'status' => DB::raw("CASE WHEN status = 'success' THEN 'done' ELSE status END"),
        ]);

        Schema::table('lead_site_visit_tasks', function (Blueprint $table) {
            $table->dropIndex(['employee_id', 'status', 'visit_date']);
            $table->dropConstrainedForeignId('employee_id');
            $table->dropConstrainedForeignId('requested_by');
            $table->foreign('assigned_to')->references('id')->on('employees')->restrictOnDelete();
        });
    }
};
