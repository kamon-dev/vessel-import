<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->foreignId('from_port_id')->constrained('ports');
            $table->foreignId('to_port_id')->constrained('ports');
            $table->string('leg_type', 30)->default('main'); // main, transshipment, feeder
            $table->string('vessel_name')->nullable();
            $table->string('voyage_number', 60)->nullable();
            $table->dateTime('etd')->nullable();
            $table->dateTime('atd')->nullable();
            $table->dateTime('eta')->nullable();
            $table->dateTime('ata')->nullable();
            $table->string('status', 30)->default('scheduled'); // scheduled, departed, in_transit, arrived, delayed
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_legs');
    }
};
