<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visit_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('service_title', 150);
            $table->string('name', 150);
            $table->string('phone', 50);
            $table->string('email', 254);
            $table->date('visit_date');
            $table->time('visit_time');
            $table->text('message')->nullable();
            $table->timestamps();
            $table->index(['service_id', 'visit_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visit_bookings');
    }
};
