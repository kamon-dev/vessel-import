<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->string('event_type', 50)->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->string('location', 150)->nullable();
            $table->string('source', 30)->default('manual'); // manual, auto_engine, scheduler
            $table->string('actor_name', 100)->default('Exim Planner');
            $table->json('metadata')->nullable();
            $table->dateTime('logged_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_logs');
    }
};
