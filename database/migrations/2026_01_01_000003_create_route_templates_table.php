<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('route_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->foreignId('origin_port_id')->constrained('ports')->cascadeOnDelete();
            $table->foreignId('destination_port_id')->constrained('ports')->cascadeOnDelete();
            $table->string('carrier', 120)->nullable();
            $table->unsignedSmallInteger('total_transit_days')->default(7);
            $table->boolean('is_default')->default(true);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('route_template_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_template_id')->constrained('route_templates')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->foreignId('from_port_id')->constrained('ports')->cascadeOnDelete();
            $table->foreignId('to_port_id')->constrained('ports')->cascadeOnDelete();
            $table->unsignedSmallInteger('transit_days')->default(3);
            $table->unsignedSmallInteger('port_stay_days')->default(1);
            $table->string('leg_type', 30)->default('main'); // main, transshipment, feeder
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_template_legs');
        Schema::dropIfExists('route_templates');
    }
};
