<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->string('alert_key', 120)->index();
            $table->string('alert_type', 50)->index();
            $table->string('severity', 20)->default('warning'); // info, warning, critical
            $table->string('title');
            $table->text('message');
            $table->integer('delay_hours')->default(0);
            $table->integer('delay_days')->default(0);
            $table->string('status', 20)->default('unread')->index(); // unread, acknowledged, resolved
            $table->dateTime('triggered_at')->index();
            $table->dateTime('acknowledged_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_alerts');
    }
};
